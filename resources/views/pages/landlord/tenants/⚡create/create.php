<?php

declare(strict_types=1);

use App\Actions\Landlord\CreateTenantFromLandlordAction;
use App\Enums\BillingCycle;
use App\Enums\BillingMode;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Layout('layouts::landlord')] #[Title('Aprovisionar Nueva Clínica · Landlord')] class extends Component
{
    public string $name = '';

    public string $nit = '';

    public string $reps_code = '';

    public string $subdomain = '';

    public string $timezone = 'America/Bogota';

    public string $city = '';

    public string $contact_name = '';

    public string $contact_email = '';

    public string $billing_email = '';

    public string $contact_phone = '';

    public string $internal_notes = '';

    public string $saas_plan_id = '';

    public string $billing_cycle = 'monthly';

    public string $billing_mode = 'fluvia_auto';

    public string $activation_mode = 'trial';

    public string $price_agreed_cop = '';

    public int $trial_days = 14;

    public string $grace_days_override = '';

    public bool $auto_suspend = true;

    public string $admin_name = '';

    public string $admin_email = '';

    public function mount(): void
    {
        $this->authorize('create', Tenant::class);

        $defaultPlan = SaasPlan::query()->active()->orderByDesc('is_featured')->orderBy('sort_order')->first();

        if ($defaultPlan instanceof SaasPlan) {
            $this->saas_plan_id = (string) $defaultPlan->id;
            $this->price_agreed_cop = $defaultPlan->price_monthly_cop;
            $this->trial_days = $defaultPlan->trial_days;
        }
    }

    public function updatedSaasPlanId(): void
    {
        $this->syncPricingFromPlan();
    }

    public function updatedBillingCycle(): void
    {
        $this->syncPricingFromPlan();
    }

    public function updatedBillingMode(): void
    {
        if ($this->billing_mode === BillingMode::ManualCourtesy->value) {
            $this->price_agreed_cop = '0.00';
            $this->auto_suspend = false;
            $this->activation_mode = 'immediate';
        } else {
            $this->auto_suspend = true;
            $this->syncPricingFromPlan();
        }
    }

    public function updatedSubdomain(string $value): void
    {
        $this->subdomain = Str::lower(trim($value));
    }

    public function provisionTenant(CreateTenantFromLandlordAction $action): void
    {
        $this->authorize('create', Tenant::class);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'nit' => ['required', 'string', 'max:32'],
            'reps_code' => ['nullable', 'regex:/^\d{12}$/'],
            'subdomain' => ['required', 'string', 'max:50'],
            'timezone' => ['required', 'string', 'max:64'],
            'city' => ['nullable', 'string', 'max:120'],
            'contact_name' => ['nullable', 'string', 'max:160'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'billing_email' => ['nullable', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
            'saas_plan_id' => ['required', 'integer', 'exists:saas_plans,id'],
            'billing_cycle' => ['required', Rule::enum(BillingCycle::class)],
            'billing_mode' => ['required', Rule::enum(BillingMode::class)],
            'activation_mode' => ['required', Rule::in(['trial', 'pending_payment', 'immediate'])],
            'price_agreed_cop' => ['nullable', 'numeric', 'min:0'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:180'],
            'grace_days_override' => ['nullable', 'integer', 'min:0', 'max:60'],
            'auto_suspend' => ['boolean'],
            'admin_name' => ['required', 'string', 'max:160'],
            'admin_email' => ['required', 'email', 'max:190'],
        ], [
            'reps_code.regex' => 'El código REPS debe tener exactamente 12 dígitos numéricos.',
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $result = $action->handle([
            'name' => $validated['name'],
            'nit' => $validated['nit'],
            'reps_code' => $validated['reps_code'] ?? null,
            'subdomain' => $validated['subdomain'],
            'timezone' => $validated['timezone'],
            'city' => $validated['city'] ?? null,
            'contact_name' => $validated['contact_name'] ?? null,
            'contact_email' => $validated['contact_email'] ?? null,
            'billing_email' => $validated['billing_email'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? null,
            'internal_notes' => $validated['internal_notes'] ?? null,
            'saas_plan_id' => (int) $validated['saas_plan_id'],
            'billing_cycle' => $validated['billing_cycle'],
            'billing_mode' => $validated['billing_mode'],
            'activation_mode' => $validated['activation_mode'],
            'price_agreed_cop' => $validated['price_agreed_cop'] ?? null,
            'trial_days' => (int) $validated['trial_days'],
            'grace_days_override' => $validated['grace_days_override'] ?? null,
            'auto_suspend' => (bool) ($validated['auto_suspend'] ?? true),
            'admin_name' => $validated['admin_name'],
            'admin_email' => $validated['admin_email'],
        ], $user);

        if ($result['generated_password'] !== null) {
            session()->flash('landlord_onetime_password', [
                'email' => $result['admin']->email,
                'password' => $result['generated_password'],
            ]);
        }

        $this->redirectRoute('landlord.tenants.show', ['tenant' => $result['tenant']], navigate: true);
    }

    /**
     * @return Collection<int, SaasPlan>
     */
    #[Computed]
    public function activePlans(): Collection
    {
        return SaasPlan::query()->active()->orderBy('sort_order')->get();
    }

    /**
     * @return array{available: bool, message: string}
     */
    #[Computed]
    public function subdomainStatus(): array
    {
        $clean = Str::lower(trim($this->subdomain));

        if ($clean === '') {
            return ['available' => false, 'message' => 'Ingrese un subdominio'];
        }

        if (preg_match('/^[a-z0-9](?:[a-z0-9-]{1,48}[a-z0-9])$/', $clean) !== 1) {
            return ['available' => false, 'message' => 'Formato inválido (3-50 minúsculas/números/guiones)'];
        }

        /** @var array<int, string> $reserved */
        $reserved = array_map(
            static fn (string $item): string => Str::lower(trim($item)),
            (array) config('tenancy.reserved_subdomains', []),
        );

        if (in_array($clean, $reserved, true)) {
            return ['available' => false, 'message' => 'Subdominio reservado'];
        }

        if (Tenant::query()->where('subdomain', $clean)->exists()) {
            return ['available' => false, 'message' => 'Ya está en uso'];
        }

        return ['available' => true, 'message' => 'Disponible'];
    }

    private function syncPricingFromPlan(): void
    {
        if ($this->saas_plan_id === '') {
            return;
        }

        $plan = SaasPlan::query()->find((int) $this->saas_plan_id);

        if (! $plan instanceof SaasPlan) {
            return;
        }

        $cycle = BillingCycle::tryFrom($this->billing_cycle) ?? BillingCycle::Monthly;
        $this->trial_days = $plan->trial_days;

        if ($this->billing_mode !== BillingMode::ManualCourtesy->value) {
            $this->price_agreed_cop = $plan->priceForCycle($cycle);
        }
    }
};
