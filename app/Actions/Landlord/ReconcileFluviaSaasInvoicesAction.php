<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\Contracts\Landlord\FluviaSaasBillingClientInterface;
use App\Enums\SaasInvoiceStatus;
use App\Models\LandlordBillingConnection;
use App\Models\SaasInvoice;
use Throwable;

readonly class ReconcileFluviaSaasInvoicesAction
{
    public function __construct(
        private FluviaSaasBillingClientInterface $client,
        private RecordSaasInvoicePaymentAction $paymentRecorder,
    ) {}

    /**
     * Consulta a Fluvia SaaS el estado real de las facturas abiertas/vencidas (red de seguridad anti-webhook perdido).
     *
     * @return array{checked: int, settled: int, failed: int}
     */
    public function handle(?SaasInvoice $onlyInvoice = null): array
    {
        $connection = LandlordBillingConnection::activeFluvia();

        if (! $connection instanceof LandlordBillingConnection || ! $connection->canDispatch()) {
            return ['checked' => 0, 'settled' => 0, 'failed' => 0];
        }

        $query = SaasInvoice::query()
            ->whereNotNull('fluvia_invoice_id')
            ->whereIn('status', [
                SaasInvoiceStatus::Issued->value,
                SaasInvoiceStatus::PartiallyPaid->value,
                SaasInvoiceStatus::Overdue->value,
            ]);

        if ($onlyInvoice instanceof SaasInvoice) {
            $query->whereKey($onlyInvoice->id);
        }

        $invoices = $query->get();
        $checked = 0;
        $settled = 0;
        $failed = 0;

        foreach ($invoices as $invoice) {
            $checked++;

            try {
                $remote = $this->client->fetchInvoiceStatus($connection, (string) $invoice->fluvia_invoice_id);

                if ($remote['pdf_url'] !== null && $invoice->fluvia_pdf_url === null) {
                    $invoice->update(['fluvia_pdf_url' => $remote['pdf_url']]);
                }

                if ($remote['status'] === 'paid' || $remote['paid_amount'] >= (float) $invoice->total_cop) {
                    $this->paymentRecorder->handle(
                        invoice: $invoice,
                        paidAmount: $remote['paid_amount'],
                        markFullPaid: true,
                        paymentReference: $remote['payment_reference'] ?? 'reconcile-fluvia',
                        actor: null,
                        source: 'scheduler',
                    );
                    $settled++;
                } elseif ($remote['paid_amount'] > (float) $invoice->paid_cop && $remote['paid_amount'] > 0) {
                    $this->paymentRecorder->handle(
                        invoice: $invoice,
                        paidAmount: $remote['paid_amount'],
                        markFullPaid: false,
                        paymentReference: $remote['payment_reference'] ?? 'reconcile-fluvia-partial',
                        actor: null,
                        source: 'scheduler',
                    );
                    $settled++;
                } elseif ($remote['status'] === 'voided' || $remote['status'] === 'cancelled') {
                    $this->paymentRecorder->markVoided($invoice, actor: null, source: 'scheduler');
                    $settled++;
                }
            } catch (Throwable) {
                $failed++;
            }
        }

        return [
            'checked' => $checked,
            'settled' => $settled,
            'failed' => $failed,
        ];
    }
}
