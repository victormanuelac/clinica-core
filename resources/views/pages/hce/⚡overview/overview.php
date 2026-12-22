<?php

declare(strict_types=1);

use App\Actions\Audit\RecordAuditLogAction;
use App\Actions\Clinical\OpenClinicalEncounterAction;
use App\Enums\AuditAction;
use App\Enums\EncounterType;
use App\Models\ClinicalEncounter;
use App\Models\ConsultingRoom;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Historia Clínica General')] class extends Component
{
    public Patient $patient;

    public bool $showConsultationForm = false;

    public string $professional_id = '';

    public string $encounter_type = 'outpatient';

    public string $location_unit = '';

    public function mount(RecordAuditLogAction $auditLog, TenantContext $tenantContext): void
    {
        if ($this->patient->tenant_id !== $tenantContext->id()) {
            abort(404);
        }

        $this->authorize('viewAny', ClinicalEncounter::class);

        $user = Auth::user();

        if ($user instanceof User) {
            $ownProfessional = Professional::query()
                ->with('consultingRooms')
                ->active()
                ->where('user_id', $user->id)
                ->first();

            if ($ownProfessional instanceof Professional) {
                $this->professional_id = (string) $ownProfessional->id;
                $primaryRoom = $ownProfessional->primaryConsultingRoom();
                $this->location_unit = $primaryRoom instanceof ConsultingRoom ? $primaryRoom->name : '';
            }

            $auditLog->handle(
                action: AuditAction::View,
                auditable: $this->patient,
                actor: $user,
                metadata: [
                    'context' => 'hce_general_overview',
                    'patient_uuid' => $this->patient->uuid,
                ],
                tenantId: $this->patient->tenant_id,
            );
        }
    }

    public function updatedProfessionalId(string $value): void
    {
        if ($value === '') {
            return;
        }

        $professional = $this->professionals()->firstWhere('id', (int) $value);

        if ($professional instanceof Professional) {
            $primaryRoom = $professional->primaryConsultingRoom();
            $this->location_unit = $primaryRoom instanceof ConsultingRoom ? $primaryRoom->name : '';
        }
    }

    public function toggleNewConsultationForm(): void
    {
        $this->authorize('create', ClinicalEncounter::class);
        $this->showConsultationForm = ! $this->showConsultationForm;
    }

    public function startNewConsultation(OpenClinicalEncounterAction $action): void
    {
        $this->authorize('create', ClinicalEncounter::class);

        $validated = $this->validate([
            'professional_id' => ['required', 'integer'],
            'encounter_type' => ['required', 'string'],
            'location_unit' => ['nullable', 'string', 'max:64'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $encounter = $action->handle([
            'patient_id' => $this->patient->id,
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
    public function visits(): Collection
    {
        return ClinicalEncounter::query()
            ->with([
                'professional.user',
                'payerContract',
                'evolution',
                'diagnoses',
                'procedures',
                'addenda.author',
                'informedConsents',
            ])
            ->where('patient_id', $this->patient->id)
            ->orderByDesc('opened_at')
            ->get();
    }

    /**
     * @return Collection<int, Professional>
     */
    #[Computed]
    public function professionals(): Collection
    {
        return Professional::query()
            ->with(['user', 'consultingRooms'])
            ->active()
            ->orderBy('specialty')
            ->get();
    }

    /**
     * @return Collection<int, ConsultingRoom>
     */
    #[Computed]
    public function consultingRooms(): Collection
    {
        return ConsultingRoom::query()
            ->active()
            ->orderBy('name')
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
