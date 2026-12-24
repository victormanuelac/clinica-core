<?php

declare(strict_types=1);

use App\Actions\Landlord\UpdateTenantAction;
use App\Models\Tenant;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Layout('layouts::landlord')] #[Title('Editar Clínica · Landlord')] class extends Component
{
    public Tenant $tenant;

    public string $name = '';

    public string $nit = '';

    public string $reps_code = '';

    public string $subdomain = '';

    public bool $allow_subdomain_change = false;

    public string $timezone = 'America/Bogota';

    public string $city = '';

    public string $contact_name = '';

    public string $contact_email = '';

    public string $billing_email = '';

    public string $contact_phone = '';

    public string $internal_notes = '';

    public function mount(): void
    {
        $this->authorize('update', $this->tenant);

        $this->name = $this->tenant->name;
        $this->nit = $this->tenant->nit;
        $this->reps_code = $this->tenant->reps_code ?? '';
        $this->subdomain = $this->tenant->subdomain;
        $this->timezone = $this->tenant->timezone;
        $this->city = $this->tenant->city ?? '';
        $this->contact_name = $this->tenant->contact_name ?? '';
        $this->contact_email = $this->tenant->contact_email ?? '';
        $this->billing_email = $this->tenant->billing_email ?? '';
        $this->contact_phone = $this->tenant->contact_phone ?? '';
        $this->internal_notes = $this->tenant->internal_notes ?? '';
    }

    public function save(UpdateTenantAction $action): void
    {
        $this->authorize('update', $this->tenant);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'nit' => ['required', 'string', 'max:32'],
            'reps_code' => ['nullable', 'regex:/^\d{12}$/'],
            'subdomain' => ['required', 'string', 'max:50'],
            'allow_subdomain_change' => ['boolean'],
            'timezone' => ['required', 'string', 'max:64'],
            'city' => ['nullable', 'string', 'max:120'],
            'contact_name' => ['nullable', 'string', 'max:160'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'billing_email' => ['nullable', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'reps_code.regex' => 'El código REPS debe tener exactamente 12 dígitos numéricos.',
        ]);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $updated = $action->handle($this->tenant, [
            'name' => $validated['name'],
            'nit' => $validated['nit'],
            'reps_code' => $validated['reps_code'] ?? null,
            'subdomain' => Str::lower(trim($validated['subdomain'])),
            'allow_subdomain_change' => (bool) ($validated['allow_subdomain_change'] ?? false),
            'timezone' => $validated['timezone'],
            'city' => $validated['city'] ?? null,
            'contact_name' => $validated['contact_name'] ?? null,
            'contact_email' => $validated['contact_email'] ?? null,
            'billing_email' => $validated['billing_email'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? null,
            'internal_notes' => $validated['internal_notes'] ?? null,
        ], $actor);

        Flux::toast(variant: 'success', text: 'Datos institucionales de la clínica actualizados.');

        $this->redirectRoute('landlord.tenants.show', ['tenant' => $updated], navigate: true);
    }
};
