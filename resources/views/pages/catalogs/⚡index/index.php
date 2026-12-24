<?php

declare(strict_types=1);

use App\Enums\ClinicPermission;
use App\Enums\DiagnosisSystem;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\MedicationCode;
use App\Models\Patient;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Catálogos CIE, CUPS y CUM')] class extends Component
{
    public string $search = '';

    public string $diagnosisSystem = 'all';

    public bool $showInactive = false;

    public bool $showCreateForm = false;

    public string $entryType = 'cie10';

    public string $newCode = '';

    public string $newDescription = '';

    public string $newCategory = '';

    public string $newIumCode = '';

    public string $newConcentration = '';

    public string $newPharmaceuticalForm = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Patient::class);
    }

    public function saveCatalogEntry(): void
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->can(ClinicPermission::TenantSettingsManage->value)) {
            abort(403);
        }

        $validated = $this->validate([
            'entryType' => ['required', Rule::in(['cie10', 'cie11', 'cups', 'medication'])],
            'newCode' => ['required', 'string', 'max:32'],
            'newDescription' => ['required', 'string', 'max:500'],
            'newCategory' => ['nullable', 'string', 'max:120'],
            'newIumCode' => ['nullable', 'string', 'max:32'],
            'newConcentration' => ['nullable', 'string', 'max:80'],
            'newPharmaceuticalForm' => ['nullable', 'string', 'max:120'],
        ]);

        $code = strtoupper(trim($validated['newCode']));
        $description = trim($validated['newDescription']);
        $category = trim((string) ($validated['newCategory'] ?? ''));

        if ($validated['entryType'] === 'cups') {
            CupsProcedure::query()->updateOrCreate(
                ['code' => $code],
                [
                    'description' => $description,
                    'group_code' => $category !== '' ? mb_substr($category, 0, 32) : '01',
                    'is_active' => true,
                ],
            );
        } elseif ($validated['entryType'] === 'medication') {
            $iumCode = strtoupper(trim((string) ($validated['newIumCode'] ?? '')));
            $concentration = trim((string) ($validated['newConcentration'] ?? ''));
            $form = trim((string) ($validated['newPharmaceuticalForm'] ?? ''));

            MedicationCode::query()->updateOrCreate(
                ['cum_code' => $code],
                [
                    'ium_code' => $iumCode !== '' ? $iumCode : null,
                    'dci_name' => mb_substr($description, 0, 255),
                    'concentration' => $concentration !== '' ? $concentration : null,
                    'pharmaceutical_form' => $form !== '' ? $form : null,
                    'unit_measure' => $category !== '' ? mb_substr(strtoupper($category), 0, 32) : null,
                    'is_active' => true,
                ],
            );
        } else {
            DiagnosisCode::query()->updateOrCreate(
                ['system' => DiagnosisSystem::from($validated['entryType'])->value, 'code' => $code],
                [
                    'description' => $description,
                    'chapter' => $category !== '' ? $category : null,
                    'is_active' => true,
                ],
            );
        }

        $this->reset(['newCode', 'newDescription', 'newCategory', 'newIumCode', 'newConcentration', 'newPharmaceuticalForm', 'showCreateForm']);

        Flux::toast(variant: 'success', text: 'Código normativo guardado en catálogo.');
    }

    public function toggleActive(string $catalog, int $id): void
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->can(ClinicPermission::TenantSettingsManage->value)) {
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

        Flux::toast(
            variant: 'success',
            text: $record->is_active ? 'Código reactivado en catálogo.' : 'Código inactivado en catálogo.',
        );
    }

    /**
     * @return Collection<int, DiagnosisCode>
     */
    #[Computed]
    public function diagnoses(): Collection
    {
        $query = DiagnosisCode::query()->orderBy('code');

        if (! $this->showInactive) {
            $query->active();
        }

        if ($this->diagnosisSystem !== 'all') {
            $system = DiagnosisSystem::tryFrom($this->diagnosisSystem);

            if ($system !== null) {
                $query->forSystem($system);
            }
        }

        return $query->search($this->search)->limit(30)->get();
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

        return $query
            ->search($this->search)
            ->limit(30)
            ->get();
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

        return $query
            ->search($this->search)
            ->limit(30)
            ->get();
    }
};
