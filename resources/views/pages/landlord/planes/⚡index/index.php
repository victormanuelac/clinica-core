<?php

declare(strict_types=1);

use App\Actions\Landlord\SaveSaasPlanAction;
use App\Actions\Landlord\ToggleSaasPlanStatusAction;
use App\Models\SaasPlan;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Layout('layouts::landlord')] #[Title('Planes SaaS · Landlord')] class extends Component
{
    public string $priceView = 'monthly';

    public bool $showInactive = false;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public string $description = '';

    public string $price_monthly_cop = '';

    public string $price_quarterly_cop = '';

    public string $price_yearly_cop = '';

    public string $fluvia_item_code_monthly = '';

    public string $fluvia_item_code_yearly = '';

    public int $trial_days = 14;

    public int $grace_days = 7;

    public string $max_users = '';

    public string $max_professionals = '';

    public string $max_consulting_rooms = '';

    public bool $is_active = true;

    public bool $is_featured = false;

    public int $sort_order = 10;

    /** @var array<string, bool> */
    public array $feature_flags = [];

    public function mount(): void
    {
        $this->authorize('viewAny', SaasPlan::class);
        $this->resetFeatureFlags();
    }

    public function startCreate(): void
    {
        $this->authorize('create', SaasPlan::class);

        $this->reset([
            'editingId',
            'code',
            'name',
            'description',
            'price_monthly_cop',
            'price_quarterly_cop',
            'price_yearly_cop',
            'fluvia_item_code_monthly',
            'fluvia_item_code_yearly',
            'max_users',
            'max_professionals',
            'max_consulting_rooms',
            'is_featured',
        ]);
        $this->trial_days = 14;
        $this->grace_days = 7;
        $this->is_active = true;
        $this->sort_order = 10;
        $this->resetFeatureFlags();
        $this->showForm = true;
    }

    public function startEdit(int $planId): void
    {
        $plan = SaasPlan::query()->findOrFail($planId);
        $this->authorize('update', $plan);

        $this->fillFromPlan($plan, duplicate: false);
        $this->showForm = true;
    }

    public function startDuplicate(int $planId): void
    {
        $plan = SaasPlan::query()->findOrFail($planId);
        $this->authorize('create', SaasPlan::class);

        $this->fillFromPlan($plan, duplicate: true);
        $this->showForm = true;
    }

    public function savePlan(SaveSaasPlanAction $action): void
    {
        $existing = $this->editingId !== null ? SaasPlan::query()->findOrFail($this->editingId) : null;

        if ($existing instanceof SaasPlan) {
            $this->authorize('update', $existing);
        } else {
            $this->authorize('create', SaasPlan::class);
        }

        $validated = $this->validate([
            'code' => ['required', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:600'],
            'price_monthly_cop' => ['required', 'numeric', 'min:0'],
            'price_quarterly_cop' => ['nullable', 'numeric', 'min:0'],
            'price_yearly_cop' => ['nullable', 'numeric', 'min:0'],
            'fluvia_item_code_monthly' => ['nullable', 'string', 'max:64'],
            'fluvia_item_code_yearly' => ['nullable', 'string', 'max:64'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:180'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:60'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'max_professionals' => ['nullable', 'integer', 'min:1'],
            'max_consulting_rooms' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'price_monthly_cop' => $validated['price_monthly_cop'],
            'price_quarterly_cop' => $validated['price_quarterly_cop'] ?? null,
            'price_yearly_cop' => $validated['price_yearly_cop'] ?? null,
            'fluvia_item_code_monthly' => $validated['fluvia_item_code_monthly'] ?? null,
            'fluvia_item_code_yearly' => $validated['fluvia_item_code_yearly'] ?? null,
            'trial_days' => (int) $validated['trial_days'],
            'grace_days' => (int) $validated['grace_days'],
            'max_users' => $validated['max_users'] ?? null,
            'max_professionals' => $validated['max_professionals'] ?? null,
            'max_consulting_rooms' => $validated['max_consulting_rooms'] ?? null,
            'feature_flags' => $this->feature_flags,
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'is_featured' => (bool) ($validated['is_featured'] ?? false),
            'sort_order' => (int) $validated['sort_order'],
        ], $user, $existing);

        $this->showForm = false;
        $this->editingId = null;

        Flux::toast(variant: 'success', text: 'Plan SaaS guardado en catálogo.');
    }

    public function toggleStatus(int $planId, ToggleSaasPlanStatusAction $action): void
    {
        $plan = SaasPlan::query()->findOrFail($planId);
        $this->authorize('toggle', $plan);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $updated = $action->handle($plan, $user);

        Flux::toast(
            variant: 'success',
            text: $updated->is_active ? 'Plan SaaS activado para nuevas clínicas.' : 'Plan SaaS inactivado (suscripciones actuales intactas).',
        );
    }

    /**
     * @return Collection<int, SaasPlan>
     */
    #[Computed]
    public function plans(): Collection
    {
        return SaasPlan::query()
            ->withCount('subscriptions')
            ->when(! $this->showInactive, static fn ($q) => $q->active())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function availableFeatures(): array
    {
        return SaasPlan::availableFeatures();
    }

    private function fillFromPlan(SaasPlan $plan, bool $duplicate): void
    {
        $this->editingId = $duplicate ? null : $plan->id;
        $this->code = $duplicate ? $plan->code.'-copia' : $plan->code;
        $this->name = $duplicate ? $plan->name.' (Copia)' : $plan->name;
        $this->description = $plan->description ?? '';
        $this->price_monthly_cop = $plan->price_monthly_cop;
        $this->price_quarterly_cop = $plan->price_quarterly_cop ?? '';
        $this->price_yearly_cop = $plan->price_yearly_cop ?? '';
        $this->fluvia_item_code_monthly = $plan->fluvia_item_code_monthly ?? '';
        $this->fluvia_item_code_yearly = $plan->fluvia_item_code_yearly ?? '';
        $this->trial_days = $plan->trial_days;
        $this->grace_days = $plan->grace_days;
        $this->max_users = $plan->max_users !== null ? (string) $plan->max_users : '';
        $this->max_professionals = $plan->max_professionals !== null ? (string) $plan->max_professionals : '';
        $this->max_consulting_rooms = $plan->max_consulting_rooms !== null ? (string) $plan->max_consulting_rooms : '';
        $this->is_active = $plan->is_active;
        $this->is_featured = $duplicate ? false : $plan->is_featured;
        $this->sort_order = $plan->sort_order;

        $flags = $plan->feature_flags ?? [];
        $this->feature_flags = [];

        foreach (array_keys(SaasPlan::availableFeatures()) as $key) {
            $this->feature_flags[$key] = (bool) ($flags[$key] ?? false);
        }
    }

    private function resetFeatureFlags(): void
    {
        $this->feature_flags = [];

        foreach (array_keys(SaasPlan::availableFeatures()) as $key) {
            $this->feature_flags[$key] = in_array($key, ['agenda_hce', 'patients_pdf_qr'], true);
        }
    }
};
