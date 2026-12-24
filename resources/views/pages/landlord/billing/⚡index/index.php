<?php

declare(strict_types=1);

use App\Actions\Landlord\EvaluateSaasBillingLifecycleAction;
use App\Actions\Landlord\ReconcileFluviaSaasInvoicesAction;
use App\Actions\Landlord\RecordSaasInvoicePaymentAction;
use App\Actions\Landlord\SaveLandlordBillingConnectionAction;
use App\Contracts\Landlord\FluviaSaasBillingClientInterface;
use App\Enums\SaasInvoiceStatus;
use App\Jobs\Landlord\EmitSaasInvoiceToFluviaJob;
use App\Models\LandlordBillingConnection;
use App\Models\LandlordBillingSyncLog;
use App\Models\SaasInvoice;
use App\Models\Tenant;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

return new #[Layout('layouts::landlord')] #[Title('Facturación Fluvia SaaS · Landlord')] class extends Component
{
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'invoices';

    public string $search = '';

    public string $statusFilter = 'all';

    public string $base_url = '';

    public string $tenant_host = '';

    public string $api_token = '';

    public string $webhook_secret = '';

    public int $emit_days_before_cutoff = 5;

    public int $default_payment_days = 5;

    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorize('viewAny', Tenant::class);

        $connection = LandlordBillingConnection::activeFluvia();

        if ($connection instanceof LandlordBillingConnection) {
            $this->base_url = $connection->base_url;
            $this->tenant_host = $connection->tenant_host;
            $this->emit_days_before_cutoff = $connection->emit_days_before_cutoff;
            $this->default_payment_days = $connection->default_payment_days;
            $this->is_active = $connection->is_active;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function saveConnection(SaveLandlordBillingConnectionAction $action): void
    {
        $this->authorize('create', Tenant::class);

        $validated = $this->validate([
            'base_url' => ['required', 'url', 'max:255'],
            'tenant_host' => ['required', 'string', 'max:190'],
            'api_token' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:500'],
            'emit_days_before_cutoff' => ['required', 'integer', 'min:0', 'max:30'],
            'default_payment_days' => ['required', 'integer', 'min:1', 'max:60'],
            'is_active' => ['boolean'],
        ]);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle([
            'base_url' => $validated['base_url'],
            'tenant_host' => $validated['tenant_host'],
            'api_token' => $validated['api_token'] ?? null,
            'webhook_secret' => $validated['webhook_secret'] ?? null,
            'emit_days_before_cutoff' => (int) $validated['emit_days_before_cutoff'],
            'default_payment_days' => (int) $validated['default_payment_days'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ], $actor);

        $this->reset(['api_token', 'webhook_secret']);

        Flux::toast(variant: 'success', text: 'Conexión Fluvia SaaS del Operador guardada con cifrado en reposo.');
    }

    public function testConnection(FluviaSaasBillingClientInterface $client): void
    {
        $this->authorize('create', Tenant::class);

        $connection = LandlordBillingConnection::activeFluvia();

        if (! $connection instanceof LandlordBillingConnection || ! $connection->canDispatch()) {
            Flux::toast(variant: 'warning', text: 'Configure URL, token y active la conexión antes de probar.');

            return;
        }

        $ok = $client->verifyConnection($connection);

        if ($ok) {
            $connection->update(['last_verified_at' => now()->utc()]);
            Flux::toast(variant: 'success', text: 'Conexión verificada correctamente contra Fluvia SaaS.');
        } else {
            Flux::toast(variant: 'danger', text: 'Fluvia SaaS rechazó la verificación del token o no respondió.');
        }
    }

    public function confirmManualPayment(int $invoiceId, RecordSaasInvoicePaymentAction $action): void
    {
        $this->authorize('create', Tenant::class);

        $invoice = SaasInvoice::query()->findOrFail($invoiceId);
        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle(
            invoice: $invoice,
            markFullPaid: true,
            paymentReference: 'manual-landlord-'.now()->format('YmdHis'),
            actor: $actor,
            source: 'user',
        );

        Flux::toast(variant: 'success', text: 'Pago confirmado. Suscripción actualizada y clínica activada si aplicaba.');
    }

    public function retrySync(int $invoiceId): void
    {
        $this->authorize('create', Tenant::class);

        $invoice = SaasInvoice::query()->findOrFail($invoiceId);
        $invoice->update(['sync_status' => 'pending', 'sync_error' => null]);

        EmitSaasInvoiceToFluviaJob::dispatch($invoice->id);

        Flux::toast(variant: 'success', text: 'Reintento de emisión hacia Fluvia SaaS encolado.');
    }

    public function runReconciliation(ReconcileFluviaSaasInvoicesAction $action): void
    {
        $this->authorize('create', Tenant::class);

        $summary = $action->handle();

        Flux::toast(
            variant: 'success',
            text: sprintf('Reconciliación completada: %d verificadas, %d actualizadas.', $summary['checked'], $summary['settled']),
        );
    }

    public function runBillingCycleNow(EvaluateSaasBillingLifecycleAction $action): void
    {
        $this->authorize('create', Tenant::class);

        $summary = $action->handle();

        Flux::toast(
            variant: 'success',
            text: sprintf(
                'Ciclo ejecutado: %d emitidas, %d en gracia, %d auto-suspendidas.',
                $summary['invoices_emitted'],
                $summary['entered_grace'],
                $summary['auto_suspended'],
            ),
        );
    }

    #[Computed]
    public function connection(): ?LandlordBillingConnection
    {
        return LandlordBillingConnection::activeFluvia();
    }

    /**
     * @return array{collected_month: float, pending_total: float, overdue_total: float, failed_sync_count: int}
     */
    #[Computed]
    public function billingKpis(): array
    {
        $monthStart = now()->startOfMonth()->utc();

        $collected = (float) SaasInvoice::query()
            ->where('status', SaasInvoiceStatus::Paid->value)
            ->where('paid_at', '>=', $monthStart)
            ->sum('paid_cop');

        $pending = (float) SaasInvoice::query()
            ->whereIn('status', [SaasInvoiceStatus::Issued->value, SaasInvoiceStatus::PartiallyPaid->value])
            ->sum('total_cop');

        $overdue = (float) SaasInvoice::query()
            ->where('status', SaasInvoiceStatus::Overdue->value)
            ->sum('total_cop');

        $failedSync = SaasInvoice::query()->where('sync_status', 'failed')->count();

        return [
            'collected_month' => $collected,
            'pending_total' => $pending,
            'overdue_total' => $overdue,
            'failed_sync_count' => $failedSync,
        ];
    }

    /**
     * @return LengthAwarePaginator<int, SaasInvoice>
     */
    #[Computed]
    public function invoices(): LengthAwarePaginator
    {
        $clean = trim($this->search);

        return SaasInvoice::query()
            ->with(['tenant', 'plan'])
            ->when($clean !== '', static function ($query) use ($clean): void {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $clean).'%';
                $query->where(static function ($inner) use ($like): void {
                    $inner->where('invoice_number', 'like', $like)
                        ->orWhere('fluvia_invoice_id', 'like', $like)
                        ->orWhereHas('tenant', static fn ($t) => $t->where('name', 'like', $like)->orWhere('subdomain', 'like', $like));
                });
            })
            ->when($this->statusFilter !== 'all', function ($query): void {
                if ($this->statusFilter === 'sync_failed') {
                    $query->where('sync_status', 'failed');
                } else {
                    $status = SaasInvoiceStatus::tryFrom($this->statusFilter);
                    if ($status !== null) {
                        $query->where('status', $status->value);
                    }
                }
            })
            ->latest('id')
            ->paginate(15);
    }

    /**
     * @return Collection<int, LandlordBillingSyncLog>
     */
    #[Computed]
    public function syncLogs(): Collection
    {
        return LandlordBillingSyncLog::query()
            ->with(['tenant', 'invoice'])
            ->latest('id')
            ->limit(40)
            ->get();
    }
};
