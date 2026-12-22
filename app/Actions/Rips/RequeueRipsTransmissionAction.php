<?php

declare(strict_types=1);

namespace App\Actions\Rips;

use App\Enums\MuvStatus;
use App\Models\ClinicalEncounter;
use App\Models\RipsTransmission;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use RuntimeException;

readonly class RequeueRipsTransmissionAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private GenerateAndPrevalidateRipsAction $generator,
        private QueueRipsForMuvAction $queuer,
    ) {}

    /**
     * Reprocesa individualmente una transmisión tras corregir errores clínicos sin rehacer lotes completos.
     */
    public function handle(RipsTransmission $transmission, User $actor): RipsTransmission
    {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $transmission->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para reprocesar RIPS.');
        }

        $encounter = $transmission->encounter;

        if (! $encounter instanceof ClinicalEncounter) {
            throw new RuntimeException('La transmisión RIPS no tiene atención clínica asociada.');
        }

        $transmission->validationErrors()->update(['is_resolved' => true]);

        $regenerated = $this->generator->handle(
            encounter: $encounter,
            operationType: $transmission->operation_type,
            actor: $actor,
            invoice: $transmission->healthInvoice,
            noteNumber: $transmission->note_number,
        );

        $regenerated->update([
            'base_transmission_id' => $transmission->base_transmission_id ?? $transmission->id,
        ]);

        if ($regenerated->muv_status === MuvStatus::Prevalidated) {
            return $this->queuer->handle($regenerated, $actor);
        }

        return $regenerated->load(['validationErrors', 'healthInvoice', 'encounter']);
    }
}
