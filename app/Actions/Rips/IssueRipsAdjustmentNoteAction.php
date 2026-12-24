<?php

declare(strict_types=1);

namespace App\Actions\Rips;

use App\Enums\MuvStatus;
use App\Enums\RipsOperationType;
use App\Models\ClinicalEncounter;
use App\Models\RipsTransmission;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

readonly class IssueRipsAdjustmentNoteAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private GenerateAndPrevalidateRipsAction $generator,
        private QueueRipsForMuvAction $queuer,
    ) {}

    /**
     * Emite una Nota de Ajuste RIPS (tipoNota = "RS") sin modificar montos de la factura DIAN original
     * ni alterar la HCE cerrada (acepta overrides exclusivos para corrección RIPS).
     *
     * @param  array{
     *     cups_code?: string|null,
     *     cie10_code?: string|null,
     *     cie11_code?: string|null,
     *     cie11_name?: string|null,
     *     cucon?: string|null,
     *     authorization_number?: string|null,
     *     siras_registration_number?: string|null,
     * }  $overrides
     */
    public function handle(
        RipsTransmission $baseTransmission,
        User $actor,
        bool $queueImmediately = true,
        array $overrides = [],
    ): RipsTransmission {
        $tenant = $this->tenantContext->get();

        if ($tenant === null || $baseTransmission->tenant_id !== $tenant->id) {
            throw new RuntimeException('No hay clínica activa válida para emitir Nota de Ajuste RIPS.');
        }

        $encounter = $baseTransmission->encounter;

        if (! $encounter instanceof ClinicalEncounter) {
            throw new RuntimeException('La transmisión base no tiene una atención clínica asociada.');
        }

        $noteTransmission = DB::transaction(function () use ($baseTransmission, $encounter, $actor, $overrides): RipsTransmission {
            $lockedBase = RipsTransmission::query()
                ->with(['healthInvoice'])
                ->lockForUpdate()
                ->findOrFail($baseTransmission->id);

            $latestNote = RipsTransmission::query()
                ->where('operation_type', RipsOperationType::NotaAjuste)
                ->whereNotNull('note_number')
                ->lockForUpdate()
                ->orderByDesc('id')
                ->first();

            $nextSeq = 1;

            if ($latestNote instanceof RipsTransmission && is_string($latestNote->note_number) && preg_match('/(\d+)$/', $latestNote->note_number, $matches) === 1) {
                $nextSeq = ((int) $matches[1]) + 1;
            }

            $noteNumber = sprintf('RS-%05d', $nextSeq);

            $newTransmission = $this->generator->handle(
                encounter: $encounter,
                operationType: RipsOperationType::NotaAjuste,
                actor: $actor,
                invoice: $lockedBase->healthInvoice,
                noteNumber: $noteNumber,
                overrides: $overrides,
            );

            $newTransmission->update([
                'base_transmission_id' => $lockedBase->id,
            ]);

            $lockedBase->validationErrors()->update(['is_resolved' => true]);

            return $newTransmission->refresh();
        });

        if ($queueImmediately && $noteTransmission->muv_status === MuvStatus::Prevalidated) {
            return $this->queuer->handle($noteTransmission, $actor);
        }

        return $noteTransmission->load(['validationErrors', 'healthInvoice', 'encounter']);
    }
}
