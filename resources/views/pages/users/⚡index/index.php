<?php

declare(strict_types=1);

use App\Actions\Clinic\SaveTenantUserAction;
use App\Actions\Clinic\ToggleTenantUserStatusAction;
use App\Enums\ClinicRole;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\PermissionRegistrar;

return new #[Title('Usuarios y roles')] class extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $search = '';

    public string $roleFilter = '';

    public string $statusFilter = '';

    public string $name = '';

    public string $email = '';

    public string $password = '';

    /**
     * @var array<int, string>
     */
    public array $roles = [];

    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function startCreate(): void
    {
        $this->authorize('create', User::class);

        $this->reset(['editingId', 'name', 'email', 'password', 'roles']);
        $this->roles = [ClinicRole::Recepcion->value];
        $this->is_active = true;
        $this->showForm = true;
    }

    public function startEdit(int $userId): void
    {
        $target = $this->findTenantUserOrFail($userId);
        $this->authorize('update', $target);

        $tenantId = app(TenantContext::class)->id();

        if ($tenantId !== null) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($tenantId);
            $target->unsetRelation('roles');
        }

        $membership = $target->tenants->firstWhere('id', $tenantId);

        $this->editingId = $target->id;
        $this->name = $target->name;
        $this->email = $target->email;
        $this->password = '';
        $this->roles = $target->roles->pluck('name')->map(static fn (mixed $r): string => (string) $r)->all();
        $this->is_active = $this->membershipIsActive($membership, true);
        $this->showForm = true;
    }

    public function saveUser(SaveTenantUserAction $action): void
    {
        $existing = $this->editingId !== null ? $this->findTenantUserOrFail($this->editingId) : null;

        if ($existing instanceof User) {
            $this->authorize('update', $existing);
        } else {
            $this->authorize('create', User::class);
        }

        $passwordRules = $existing instanceof User
            ? ['nullable', 'string', Password::default()]
            : ['required', 'string', Password::default()];

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => $passwordRules,
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string'],
            'is_active' => ['boolean'],
        ]);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'] ?? null,
            'roles' => $validated['roles'],
            'is_active' => (bool) $validated['is_active'],
        ], $actor, $existing);

        $this->showForm = false;
        $this->reset(['editingId', 'name', 'email', 'password', 'roles']);
        $this->is_active = true;

        Flux::toast(variant: 'success', text: $existing ? 'Usuario actualizado correctamente.' : 'Usuario creado correctamente.');
    }

    public function toggleStatus(int $userId, ToggleTenantUserStatusAction $action): void
    {
        $target = $this->findTenantUserOrFail($userId);
        $this->authorize('update', $target);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $tenantId = app(TenantContext::class)->id();
        $membership = $target->tenants->firstWhere('id', $tenantId);
        $currentlyActive = $this->membershipIsActive($membership, true);

        $action->handle($target, ! $currentlyActive, $actor);

        Flux::toast(variant: 'success', text: $currentlyActive ? 'Acceso de usuario inactivado en esta sede.' : 'Acceso de usuario activado en esta sede.');
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null) {
            return new Collection;
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($tenantId);

        $rows = User::query()
            ->whereHas('tenants', static fn ($q) => $q->where('tenants.id', $tenantId))
            ->with([
                'roles',
                'tenants' => static fn ($q) => $q->where('tenants.id', $tenantId),
            ])
            ->orderBy('name')
            ->get();

        $term = mb_strtolower(trim($this->search));

        return $rows->filter(function (User $user) use ($tenantId, $term): bool {
            $membership = $user->tenants->firstWhere('id', $tenantId);
            $isActive = $this->membershipIsActive($membership, false);

            if ($this->statusFilter === 'active' && ! $isActive) {
                return false;
            }

            if ($this->statusFilter === 'inactive' && $isActive) {
                return false;
            }

            if ($this->roleFilter !== '' && ! $user->roles->contains('name', $this->roleFilter)) {
                return false;
            }

            if ($term === '') {
                return true;
            }

            $haystack = mb_strtolower(implode(' ', [
                $user->name,
                $user->email,
                $user->roles->pluck('name')->implode(' '),
            ]));

            return str_contains($haystack, $term);
        })->values();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function professionalRethusByUser(): array
    {
        return Professional::query()
            ->pluck('rethus_number', 'user_id')
            ->all();
    }

    private function membershipIsActive(?Tenant $membership, bool $default): bool
    {
        if (! $membership instanceof Tenant) {
            return $default;
        }

        $pivot = $membership->getRelationValue('pivot');

        if (! $pivot instanceof Pivot) {
            return $default;
        }

        return (bool) ($pivot->getAttribute('is_active') ?? $default);
    }

    private function findTenantUserOrFail(int $userId): User
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null) {
            abort(404);
        }

        return User::query()
            ->whereHas('tenants', static fn ($q) => $q->where('tenants.id', $tenantId))
            ->with(['tenants' => static fn ($q) => $q->where('tenants.id', $tenantId)])
            ->findOrFail($userId);
    }
};
