<?php

declare(strict_types=1);

use App\Actions\Clinical\OpenClinicalEncounterAction;
use App\Enums\EncounterType;
use App\Models\ClinicalEncounter;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Historias Clínicas (HCE)')] class extends Component
{
    public bool $showOpenForm = false;

    public string $patient_id = '';

    public string $professional_id = '';

    public string $encounter_type = 'outpatient';

    public string $location_unit = 'Consultorio 101';

    public function mount(): void
    {
        $this->authorize('viewAny', ClinicalEncounter::class);

        $user = Auth::user();

        if ($user instanceof User) {
            $ownProfessional = Professional::query()
                ->active()
                ->where('user_id', $user->id)
                ->first();

            if ($ownProfessional instanceof Professional) {
                $this->professional_id = (string) $ownProfessional->id;
            }
        }
    }

    public function openEncounter(OpenClinicalEncounterAction $action): void
    {
        $this->authorize('create', ClinicalEncounter::class);

        $validated = $this->validate([
            'patient_id' => ['required', 'integer'],
            'professional_id' => ['required', 'integer'],
            'encounter_type' => ['required', 'string'],
            'location_unit' => ['nullable', 'string', 'max:64'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $encounter = $action->handle([
            'patient_id' => (int) $validated['patient_id'],
            'professional_id' => (int) $validated['professional_id'],
            'encounter_type' => EncounterType::from($validated['encounter_type']),
            'location_unit' => $validated['location_unit'] ?? null,
        ], $user);

        $this->redirectRoute('hce.show', ['encounter' => $encounter], navigate: true);
    }

    /**
     * @return Collection<int, ClinicalEncounter>
     */
    #[Computed]
    public function encounters(): Collection
    {
        return ClinicalEncounter::query()
            ->with(['patient', 'professional.user', 'payerContract', 'diagnoses'])
            ->latest('opened_at')
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function patients(): Collection
    {
        return Patient::query()
            ->latest('id')
            ->limit(100)
            ->get();
    }

    /**
     * @return Collection<int, Professional>
     */
    #[Computed]
    public function professionals(): Collection
    {
        return Professional::query()
            ->with('user')
            ->active()
            ->orderBy('specialty')
            ->get();
    }

    public function displayTimezone(): string
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null
            ? $tenant->timezone
            : (string) config('clinica.display_timezone', 'America/Bogota');
    }
};
