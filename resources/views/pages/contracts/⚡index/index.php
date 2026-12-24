<?php

declare(strict_types=1);

use App\Actions\Contracts\SavePayerContractAction;
use App\Actions\Contracts\SavePayerContractTariffAction;
use App\Enums\PaymentModality;
use App\Models\PayerContract;
use App\Models\PayerContractTariff;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Contratos y CUCON')] class extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $payer_nit = '';

    public string $payer_name = '';

    public string $payer_code_eps = '';

    public string $cucon_code = '';

    public string $payment_modality = 'evento';

    public string $valid_from = '';

    public string $valid_until = '';

    public bool $is_active = true;

    public ?int $tariffContractId = null;

    public string $tariff_cups_code = '';

    public string $tariff_scheme = 'soat';

    public string $tariff_unit_value = '';

    public function mount(): void
    {
        $this->authorize('viewAny', PayerContract::class);
        $this->valid_from = now((string) config('clinica.display_timezone', 'America/Bogota'))->toDateString();
    }

    public function startCreate(): void
    {
        $this->authorize('create', PayerContract::class);
        $this->reset(['editingId', 'payer_nit', 'payer_name', 'payer_code_eps', 'cucon_code', 'valid_until']);
        $this->payment_modality = PaymentModality::Evento->value;
        $this->valid_from = now((string) config('clinica.display_timezone', 'America/Bogota'))->toDateString();
        $this->is_active = true;
        $this->showForm = true;
    }

    public function startEdit(int $contractId): void
    {
        $contract = PayerContract::query()->findOrFail($contractId);
        $this->authorize('update', $contract);

        $this->editingId = $contract->id;
        $this->payer_nit = $contract->payer_nit;
        $this->payer_name = $contract->payer_name;
        $this->payer_code_eps = $contract->payer_code_eps ?? '';
        $this->cucon_code = $contract->cucon_code;
        $this->payment_modality = $contract->payment_modality->value;
        $this->valid_from = $contract->valid_from->toDateString();
        $this->valid_until = $contract->valid_until?->toDateString() ?? '';
        $this->is_active = $contract->is_active;
        $this->showForm = true;
    }

    public function openTariffs(int $contractId): void
    {
        $contract = PayerContract::query()->findOrFail($contractId);
        $this->authorize('view', $contract);

        $this->tariffContractId = $contract->id;
        $this->reset(['tariff_cups_code', 'tariff_unit_value']);
        $this->tariff_scheme = $contract->payment_modality === PaymentModality::Particular ? 'particular' : 'soat';
    }

    public function closeTariffs(): void
    {
        $this->tariffContractId = null;
        $this->reset(['tariff_cups_code', 'tariff_unit_value']);
    }

    public function saveTariff(SavePayerContractTariffAction $action): void
    {
        if ($this->tariffContractId === null) {
            return;
        }

        $contract = PayerContract::query()->findOrFail($this->tariffContractId);
        $this->authorize('update', $contract);

        $validated = $this->validate([
            'tariff_cups_code' => ['required', 'string', 'max:16'],
            'tariff_scheme' => ['required', Rule::in(['soat', 'iss', 'convenio', 'particular'])],
            'tariff_unit_value' => ['required', 'numeric', 'min:0'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($contract, [
            'cups_code' => $validated['tariff_cups_code'],
            'tariff_scheme' => $validated['tariff_scheme'],
            'unit_value' => $validated['tariff_unit_value'],
            'is_active' => true,
        ], $user);

        $this->reset(['tariff_cups_code', 'tariff_unit_value']);

        Flux::toast(variant: 'success', text: 'Tarifa CUPS guardada para el contrato.');
    }

    public function saveContract(SavePayerContractAction $action): void
    {
        $existing = $this->editingId !== null ? PayerContract::query()->findOrFail($this->editingId) : null;

        if ($existing instanceof PayerContract) {
            $this->authorize('update', $existing);
        } else {
            $this->authorize('create', PayerContract::class);
        }

        $cuconRules = $this->payment_modality === PaymentModality::Particular->value
            ? ['nullable', 'string', 'max:64']
            : ['required', 'string', 'max:64'];

        $validated = $this->validate([
            'payer_nit' => ['required', 'string', 'max:32'],
            'payer_name' => ['required', 'string', 'max:255'],
            'payer_code_eps' => ['nullable', 'string', 'max:20'],
            'cucon_code' => $cuconRules,
            'payment_modality' => ['required', Rule::enum(PaymentModality::class)],
            'valid_from' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'is_active' => ['boolean'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $cuconCode = trim((string) ($validated['cucon_code'] ?? ''));

        if ($cuconCode === '' && $validated['payment_modality'] === PaymentModality::Particular->value) {
            $cuconCode = 'PARTICULAR-'.strtoupper(substr(md5($validated['payer_nit'].$validated['valid_from']), 0, 6));
        }

        $action->handle([
            'payer_nit' => $validated['payer_nit'],
            'payer_name' => $validated['payer_name'],
            'payer_code_eps' => $validated['payer_code_eps'] ?? null,
            'cucon_code' => $cuconCode,
            'payment_modality' => $validated['payment_modality'],
            'valid_from' => $validated['valid_from'],
            'valid_until' => $validated['valid_until'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ], $user, $existing);

        $this->showForm = false;
        $this->reset(['editingId', 'payer_nit', 'payer_name', 'payer_code_eps', 'cucon_code', 'valid_until']);

        Flux::toast(variant: 'success', text: 'Contrato pagador guardado.');
    }

    /**
     * @return Collection<int, PayerContract>
     */
    #[Computed]
    public function contracts(): Collection
    {
        return PayerContract::query()
            ->withCount('tariffs')
            ->orderByDesc('is_active')
            ->orderBy('payer_name')
            ->get();
    }

    #[Computed]
    public function selectedTariffContract(): ?PayerContract
    {
        if ($this->tariffContractId === null) {
            return null;
        }

        return PayerContract::query()->find($this->tariffContractId);
    }

    /**
     * @return Collection<int, PayerContractTariff>
     */
    #[Computed]
    public function contractTariffs(): Collection
    {
        if ($this->tariffContractId === null) {
            return new Collection;
        }

        return PayerContractTariff::query()
            ->where('payer_contract_id', $this->tariffContractId)
            ->orderBy('cups_code')
            ->get();
    }

    /**
     * @return array<int, PaymentModality>
     */
    #[Computed]
    public function modalities(): array
    {
        return PaymentModality::cases();
    }
};
