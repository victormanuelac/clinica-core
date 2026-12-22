@php
    $tenantId = app(\App\Support\Tenancy\TenantContext::class)->id();
    $users = $this->users;
    $rethusMap = $this->professionalRethusByUser;
    $activeCount = $users->filter(fn ($u) => (bool) ($u->tenants->firstWhere('id', $tenantId)?->pivot->is_active ?? false))->count();
    $inactiveCount = $users->count() - $activeCount;
    $adminCount = $users->filter(fn ($u) => $u->roles->contains('name', \App\Enums\ClinicRole::AdminIps->value))->count();
@endphp

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">Usuarios y roles</h1>
            <p class="mt-1 text-sm text-stark-muted">
                Administración de cuentas de acceso a la sede, asignación de roles clínicos/administrativos y control de estado
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @can('viewAny', \App\Models\Professional::class)
                <x-stark-button :href="route('professionals.index')" variant="white" size="sm" wire:navigate>
                    <flux:icon.user-group class="size-4" />
                    Médicos y especialistas
                </x-stark-button>
            @endcan

            @can('create', \App\Models\User::class)
                <x-stark-button
                    variant="brand"
                    wire:click="startCreate"
                    data-test="create-tenant-user"
                >
                    <flux:icon.plus class="size-4" />
                    Nuevo usuario
                </x-stark-button>
            @endcan
        </div>
    </div>

    <x-stark-validation-summary />

    {{-- KPIs --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-muted">Usuarios en sede</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $users->count() }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-success-bg px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-success">Activos</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $activeCount }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-danger-bg px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-danger">Inactivos</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $inactiveCount }}</p>
        </div>
        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-info-bg px-4 py-3 shadow-brutal-sm">
            <p class="text-xs font-medium text-stark-info">Administradores IPS</p>
            <p class="mt-0.5 font-display text-2xl font-bold tabular-nums text-stark-dark">{{ $adminCount }}</p>
        </div>
    </div>

    {{-- Formulario creación / edición --}}
    @if ($showForm)
        @can('create', \App\Models\User::class)
            <x-stark-card>
                <x-slot:header>
                    <div class="flex items-center justify-between">
                        <span class="font-display text-sm font-bold">
                            {{ $editingId ? 'Editar usuario y roles en sede' : 'Registrar nuevo usuario de clínica' }}
                        </span>
                        <x-status-badge variant="info">RBAC Multi-Tenant</x-status-badge>
                    </div>
                </x-slot:header>

                <form wire:submit="saveUser" class="space-y-5">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <x-stark-input name="name" wire:model="name" label="Nombre completo" placeholder="Carlos Mendoza" required />
                        <x-stark-input name="email" type="email" wire:model="email" label="Correo electrónico" placeholder="carlos.mendoza@clinica.local" required />
                        <x-stark-input
                            name="password"
                            type="password"
                            wire:model="password"
                            :label="$editingId ? 'Nueva contraseña (opcional)' : 'Contraseña'"
                            :placeholder="$editingId ? 'Dejar vacío para conservar actual' : 'Mínimo 8 caracteres'"
                            :required="! $editingId"
                        />
                    </div>

                    <div class="space-y-2 border-t-2 border-stark-border pt-4">
                        <p class="font-display text-xs font-bold text-stark-dark">Roles asignados en esta sede</p>
                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach (\App\Enums\ClinicRole::cases() as $roleCase)
                                <label
                                    wire:key="user-role-{{ $roleCase->value }}"
                                    class="flex cursor-pointer items-center justify-between gap-2 rounded-[6px] border-2 border-stark-border px-3 py-2.5 text-xs transition-colors hover:border-stark-dark {{ $roleCase === \App\Enums\ClinicRole::EspecialistaVisitante ? 'bg-stark-alt-bg/40 schedule-stripes' : 'bg-stark-surface' }}"
                                >
                                    <span class="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            value="{{ $roleCase->value }}"
                                            wire:model="roles"
                                            class="h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-brand focus:ring-stark-dark"
                                        />
                                        <span class="font-display font-bold text-stark-dark">{{ $roleCase->label() }}</span>
                                    </span>
                                    <span class="font-mono text-[11px] text-stark-muted">{{ count($roleCase->defaultPermissions()) }} perm.</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-4 border-t-2 border-stark-border pt-4">
                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-[6px] border-2 border-stark-border bg-stark-bg px-3 py-2 text-xs font-semibold text-stark-dark">
                            <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-brand" />
                            <span>Acceso activo a esta clínica</span>
                        </label>

                        <div class="flex gap-3">
                            <x-stark-button type="button" variant="white" wire:click="$set('showForm', false)">
                                Cancelar
                            </x-stark-button>
                            <x-stark-button type="submit" variant="brand" data-test="submit-tenant-user">
                                {{ $editingId ? 'Guardar cambios' : 'Crear usuario' }}
                            </x-stark-button>
                        </div>
                    </div>
                </form>
            </x-stark-card>
        @endcan
    @endif

    {{-- Filtros y tabla --}}
    <x-stark-card contentClass="p-4 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="w-full sm:w-72">
                <x-stark-search name="search" wire:model.live.debounce.250ms="search" placeholder="Nombre, correo o rol..." aria-label="Buscar usuarios" />
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="w-full sm:w-52">
                    <x-stark-select name="roleFilter" wire:model.live="roleFilter" aria-label="Filtrar por rol">
                        <option value="">Todos los roles</option>
                        @foreach (\App\Enums\ClinicRole::cases() as $roleCase)
                            <option value="{{ $roleCase->value }}">{{ $roleCase->label() }}</option>
                        @endforeach
                    </x-stark-select>
                </div>

                <div class="w-full sm:w-44">
                    <x-stark-select name="statusFilter" wire:model.live="statusFilter" aria-label="Filtrar por estado">
                        <option value="">Todos los estados</option>
                        <option value="active">Solo activos</option>
                        <option value="inactive">Inactivos</option>
                    </x-stark-select>
                </div>
            </div>
        </div>

        <div class="fluvia-cards-wrap overflow-x-auto">
            <table data-fluvia-cards="1" class="w-full border-collapse text-left text-xs">
                <thead class="border-b-2 border-stark-dark bg-stark-surface2">
                    <tr>
                        <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Usuario</th>
                        <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Roles en clínica</th>
                        <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Perfil clínico / 2FA</th>
                        <th class="px-4 py-3 font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Estado</th>
                        <th class="px-4 py-3 text-right font-display text-[11px] font-bold uppercase tracking-wider text-stark-dark">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stark-border bg-stark-surface">
                    @forelse ($users as $member)
                        @php
                            $membership = $member->tenants->firstWhere('id', $tenantId);
                            $isActive = (bool) ($membership?->pivot->is_active ?? false);
                            $isSelf = $member->id === auth()->id();
                            $rethus = $rethusMap[$member->id] ?? null;
                        @endphp
                        <tr wire:key="tenant-user-{{ $member->id }}" class="transition-colors hover:bg-stark-surface2/60">
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-display text-sm font-bold text-stark-dark">{{ $member->name }}</span>
                                    @if ($isSelf)
                                        <x-status-badge variant="info">Tú</x-status-badge>
                                    @endif
                                </div>
                                <p class="font-mono text-[11px] text-stark-muted">{{ $member->email }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1.5">
                                    @forelse ($member->roles as $role)
                                        @php
                                            $enumRole = \App\Enums\ClinicRole::tryFrom((string) $role->name);
                                            $variant = match ($enumRole) {
                                                \App\Enums\ClinicRole::AdminIps => 'accent',
                                                \App\Enums\ClinicRole::EspecialistaVisitante => 'alt',
                                                \App\Enums\ClinicRole::Medico => 'info',
                                                \App\Enums\ClinicRole::Recepcion => 'success',
                                                default => 'neutral',
                                            };
                                        @endphp
                                        <x-status-badge :variant="$variant">
                                            {{ $enumRole?->label() ?? $role->name }}
                                        </x-status-badge>
                                    @empty
                                        <span class="text-stark-muted">Sin rol asignado</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="px-4 py-3 text-stark-text">
                                @if ($rethus !== null)
                                    <p class="font-mono text-[11px] font-semibold text-stark-dark">{{ $rethus }}</p>
                                @else
                                    <p class="text-stark-muted">Acceso administrativo / soporte</p>
                                @endif
                                <p class="mt-0.5 text-[11px] {{ $member->two_factor_confirmed_at ? 'text-stark-success font-semibold' : 'text-stark-muted' }}">
                                    {{ $member->two_factor_confirmed_at ? '2FA activo' : '2FA sin configurar' }}
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <x-status-badge :variant="$isActive ? 'success' : 'danger'">
                                    {{ $isActive ? 'Activo' : 'Inactivo' }}
                                </x-status-badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                @can('update', $member)
                                    <div class="flex flex-wrap justify-end gap-2">
                                        <x-stark-button
                                            type="button"
                                            variant="white"
                                            size="sm"
                                            wire:click="startEdit({{ $member->id }})"
                                            data-test="edit-user-{{ $member->id }}"
                                        >
                                            Editar
                                        </x-stark-button>

                                        @if (! $isSelf)
                                            <x-stark-button
                                                type="button"
                                                :variant="$isActive ? 'danger' : 'secondary'"
                                                size="sm"
                                                wire:click="toggleStatus({{ $member->id }})"
                                                data-test="toggle-user-{{ $member->id }}"
                                            >
                                                {{ $isActive ? 'Inactivar' : 'Activar' }}
                                            </x-stark-button>
                                        @endif
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-stark-muted">
                                No hay usuarios que coincidan con los filtros seleccionados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-stark-card>
</section>
