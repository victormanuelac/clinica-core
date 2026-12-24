<?php

declare(strict_types=1);

use App\Actions\Catalogs\ImportNormativeCatalogAction;
use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\DiagnosisSystem;
use App\Enums\LandlordAuditAction;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\MedicationCode;
use App\Models\Tenant;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Layout('layouts::landlord')] #[Title('Catálogos Normativos Globales · Landlord')] class extends Component
{
    public string $activeCatalog = 'cie10';

    public string $search = '';

    public bool $showInactive = false;

    public bool $showImportForm = false;

    public string $importCatalog = 'cie10';

    public string $importFormat = 'csv';

    public string $importPayload = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Tenant::class);
    }

    public function runImport(ImportNormativeCatalogAction $action): void
    {
        $this->authorize('create', Tenant::class);

        $validated = $this->validate([
            'importCatalog' => ['required', Rule::in(['cie10', 'cie11', 'cups', 'medication'])],
            'importFormat' => ['required', Rule::in(['csv', 'json'])],
            'importPayload' => ['required', 'string', 'min:5'],
        ]);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $result = $action->handle(
            catalog: $validated['importCatalog'],
            rawContent: $validated['importPayload'],
            format: $validated['importFormat'],
            actor: $actor,
        );

        $this->reset(['importPayload', 'showImportForm']);

        Flux::toast(
            variant: 'success',
            text: sprintf('Importación completada: %d registro(s) cargados, %d omitidos.', $result['imported'], $result['skipped']),
        );
    }

    public function toggleActive(string $catalog, int $id, RecordLandlordAuditLogAction $auditLog): void
    {
        $this->authorize('create', Tenant::class);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $record = match ($catalog) {
            'diagnosis' => DiagnosisCode::query()->findOrFail($id),
            'cups' => CupsProcedure::query()->findOrFail($id),
            'medication' => MedicationCode::query()->findOrFail($id),
            default => abort(404),
        };

        $record->is_active = ! $record->is_active;
        $record->save();

        $auditLog->handle(
            action: LandlordAuditAction::CatalogToggle,
            auditable: $record,
            actor: $actor,
            metadata: [
                'catalog' => $catalog,
                'is_active' => $record->is_active,
            ],
        );

        Flux::toast(
            variant: 'success',
            text: $record->is_active ? 'Registro normativo activado globalmente.' : 'Registro normativo inactivado globalmente.',
        );
    }

    /**
     * @return Collection<int, DiagnosisCode>
     */
    #[Computed]
    public function diagnoses(): Collection
    {
        $system = $this->activeCatalog === 'cie11' ? DiagnosisSystem::Cie11 : DiagnosisSystem::Cie10;

        $query = DiagnosisCode::query()
            ->forSystem($system)
            ->orderBy('code');

        if (! $this->showInactive) {
            $query->active();
        }

        return $query->search($this->search)->limit(40)->get();
    }

    /**
     * @return Collection<int, CupsProcedure>
     */
    #[Computed]
    public function procedures(): Collection
    {
        $query = CupsProcedure::query()->orderBy('code');

        if (! $this->showInactive) {
            $query->active();
        }

        return $query->search($this->search)->limit(40)->get();
    }

    /**
     * @return Collection<int, MedicationCode>
     */
    #[Computed]
    public function medications(): Collection
    {
        $query = MedicationCode::query()->orderBy('dci_name');

        if (! $this->showInactive) {
            $query->active();
        }

        return $query->search($this->search)->limit(40)->get();
    }

    /**
     * @return array{cie10: int, cie11: int, cups: int, medication: int}
     */
    #[Computed]
    public function totals(): array
    {
        return [
            'cie10' => DiagnosisCode::query()->forSystem(DiagnosisSystem::Cie10)->count(),
            'cie11' => DiagnosisCode::query()->forSystem(DiagnosisSystem::Cie11)->count(),
            'cups' => CupsProcedure::query()->count(),
            'medication' => MedicationCode::query()->count(),
        ];
    }
};
