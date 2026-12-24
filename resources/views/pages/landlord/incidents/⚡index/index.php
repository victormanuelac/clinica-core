<?php

declare(strict_types=1);

use App\Actions\Support\SavePlatformIncidentAction;
use App\Enums\PlatformIncidentKind;
use App\Enums\PlatformIncidentSeverity;
use App\Enums\PlatformIncidentStatus;
use App\Models\PlatformIncident;
use App\Models\Tenant;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Layout('layouts::landlord')] #[Title('Incidentes y mantenimientos · Landlord')] class extends Component
{
    public ?int $editingId = null;

    public string $kind = 'incident';

    public string $severity = 'degraded';

    public string $status = 'investigating';

    public string $title = '';

    public string $publicMessage = '';

    /** @var array<int, string> */
    public array $affectedModules = [];

    public string $startsAt = '';

    public string $endsAt = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Tenant::class);
        $this->startsAt = now()->timezone('America/Bogota')->format('Y-m-d\TH:i');

        $prefillCategory = trim((string) request()->query('module', ''));

        if ($prefillCategory !== '') {
            $this->affectedModules = [$prefillCategory];
        }
    }

    public function startNew(): void
    {
        $this->authorize('create', Tenant::class);
        $this->reset(['editingId', 'title', 'publicMessage', 'affectedModules', 'endsAt']);
        $this->kind = PlatformIncidentKind::Incident->value;
        $this->severity = PlatformIncidentSeverity::Degraded->value;
        $this->status = PlatformIncidentStatus::Investigating->value;
        $this->startsAt = now()->timezone('America/Bogota')->format('Y-m-d\TH:i');
    }

    public function editIncident(int $incidentId): void
    {
        $this->authorize('create', Tenant::class);
        $incident = PlatformIncident::query()->findOrFail($incidentId);

        $this->editingId = $incident->id;
        $this->kind = $incident->kind->value;
        $this->severity = $incident->severity->value;
        $this->status = $incident->status->value;
        $this->title = $incident->title;
        $this->publicMessage = $incident->public_message;
        $this->affectedModules = $incident->affected_modules ?? [];
        $this->startsAt = $incident->starts_at->timezone('America/Bogota')->format('Y-m-d\TH:i');
        $this->endsAt = $incident->ends_at?->timezone('America/Bogota')->format('Y-m-d\TH:i') ?? '';
    }

    public function saveIncident(SavePlatformIncidentAction $action): void
    {
        $this->authorize('create', Tenant::class);

        $this->validate([
            'kind' => ['required', 'string'],
            'severity' => ['required', 'string'],
            'status' => ['required', 'string'],
            'title' => ['required', 'string', 'min:5', 'max:180'],
            'publicMessage' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        /** @var User $actor */
        $actor = auth()->user();
        $existing = $this->editingId !== null ? PlatformIncident::query()->find($this->editingId) : null;

        $action->handle([
            'kind' => $this->kind,
            'severity' => $this->severity,
            'status' => $this->status,
            'title' => $this->title,
            'public_message' => $this->publicMessage,
            'affected_modules' => $this->affectedModules,
            'starts_at' => $this->startsAt !== '' ? $this->startsAt : null,
            'ends_at' => $this->endsAt !== '' ? $this->endsAt : null,
        ], $actor, $existing);

        $this->startNew();
        unset($this->incidents);
        Flux::toast(heading: 'Aviso guardado', text: 'El estado público y el banner en clínicas fueron actualizados.', variant: 'success');
    }

    public function quickResolve(int $incidentId, SavePlatformIncidentAction $action): void
    {
        $this->authorize('create', Tenant::class);
        $incident = PlatformIncident::query()->findOrFail($incidentId);
        /** @var User $actor */
        $actor = auth()->user();

        $action->handle([
            'kind' => $incident->kind,
            'severity' => $incident->severity,
            'status' => PlatformIncidentStatus::Resolved,
            'title' => $incident->title,
            'public_message' => $incident->public_message,
            'affected_modules' => $incident->affected_modules,
            'starts_at' => $incident->starts_at,
            'ends_at' => $incident->ends_at,
        ], $actor, $incident);

        unset($this->incidents);
        Flux::toast(heading: 'Incidente resuelto', text: 'Se retiró el banner de las clínicas y se actualizó /estado.', variant: 'success');
    }

    /**
     * @return Collection<int, PlatformIncident>
     */
    #[Computed]
    public function incidents(): Collection
    {
        return PlatformIncident::query()
            ->withCount('affectedTenants')
            ->latest('id')
            ->limit(30)
            ->get();
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function moduleOptions(): array
    {
        return [
            'portal_clinico' => 'Portal clínico y HCE',
            'rips_muv' => 'Motor FEV-RIPS y MUV',
            'fluvia_erp' => 'Integración Fluvia ERP',
            'google_calendar' => 'Agenda y Google Calendar',
        ];
    }
};
