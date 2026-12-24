<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                Planes SaaS y licenciamiento
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Catálogo comercial de planes, cupos operativos, módulos habilitados y códigos SKU para Fluvia ERP
            </p>
        </div>

        @can('create', \App\Models\SaasPlan::class)
            <x-stark-button type="button" variant="brand" size="sm" wire:click="startCreate" data-test="landlord-create-plan">
                <flux:icon.plus class="size-4" />
                Nuevo plan
            </x-stark-button>
        @endcan
    </div>

    <x-stark-validation-summary />

    @if ($showForm)
        <x-stark-card>
            <x-slot:header>
                <div class="flex items-center justify-between gap-2">
                    <span class="font-display text-sm font-bold">
                        {{ $editingId !== null ? 'Editar plan SaaS' : 'Registrar nuevo plan SaaS' }}
                    </span>
                    <span class="text-xs text-stark-border">Los cambios de precio no alteran suscripciones activas</span>
                </div>
            </x-slot:header>

            <form wire:submit="savePlan" class="space-y-5">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <x-stark-input name="code" wire:model="code" label="Código único (slug)" placeholder="pro" required />
                    <x-stark-input name="name" wire:model="name" label="Nombre del plan" placeholder="Plan Profesional (IPS)" required />
                    <x-stark-input name="sort_order" type="number" min="0" wire:model="sort_order" label="Orden visual" required />
                    <div class="flex items-end gap-4 pb-2">
                        <label for="plan_is_active" class="flex items-center gap-2 text-xs font-medium text-stark-text">
                            <input id="plan_is_active" type="checkbox" wire:model="is_active" class="size-4 accent-stark-brand" />
                            Activo
                        </label>
                        <label for="plan_is_featured" class="flex items-center gap-2 text-xs font-medium text-stark-text">
                            <input id="plan_is_featured" type="checkbox" wire:model="is_featured" class="size-4 accent-stark-brand" />
                            Destacado
                        </label>
                    </div>
                </div>

                <x-stark-input name="description" wire:model="description" label="Descripción comercial" placeholder="Resumen del alcance clínico y normativo del plan" />

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <x-stark-input name="price_monthly_cop" type="number" min="0" step="1000" wire:model="price_monthly_cop" label="Precio mensual (COP)" required />
                    <x-stark-input name="price_quarterly_cop" type="number" min="0" step="1000" wire:model="price_quarterly_cop" label="Precio trimestral (COP)" />
                    <x-stark-input name="price_yearly_cop" type="number" min="0" step="1000" wire:model="price_yearly_cop" label="Precio anual (COP)" />
                    <x-stark-input name="fluvia_item_code_monthly" wire:model="fluvia_item_code_monthly" label="SKU Fluvia mensual" placeholder="SKU-CLIN-PRO-M" />
                    <x-stark-input name="fluvia_item_code_yearly" wire:model="fluvia_item_code_yearly" label="SKU Fluvia anual" placeholder="SKU-CLIN-PRO-Y" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <x-stark-input name="trial_days" type="number" min="0" wire:model="trial_days" label="Días de prueba" required />
                    <x-stark-input name="grace_days" type="number" min="0" wire:model="grace_days" label="Días de gracia (mora)" required />
                    <x-stark-input name="max_users" type="number" min="1" wire:model="max_users" label="Máx. usuarios (vacío = ilimitado)" />
                    <x-stark-input name="max_professionals" type="number" min="1" wire:model="max_professionals" label="Máx. médicos" />
                    <x-stark-input name="max_consulting_rooms" type="number" min="1" wire:model="max_consulting_rooms" label="Máx. consultorios" />
                </div>

                <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-4">
                    <p class="font-display text-xs font-bold text-stark-dark">Módulos habilitados (Feature Flags)</p>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($this->availableFeatures as $featureKey => $featureLabel)
                            <label wire:key="flag-{{ $featureKey }}" for="flag_{{ $featureKey }}" class="flex items-center gap-2 text-xs text-stark-text">
                                <input
                                    id="flag_{{ $featureKey }}"
                                    type="checkbox"
                                    wire:model="feature_flags.{{ $featureKey }}"
                                    class="size-4 accent-stark-brand"
                                />
                                {{ $featureLabel }}
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="flex justify-end gap-3">
                    <x-stark-button type="button" variant="white" wire:click="$set('showForm', false)">
                        Cancelar
                    </x-stark-button>
                    <x-stark-button type="submit" variant="brand" data-test="submit-save-plan">
                        Guardar plan
                    </x-stark-button>
                </div>
            </form>
        </x-stark-card>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <x-stark-button
                type="button"
                size="sm"
                :variant="$priceView === 'monthly' ? 'dark' : 'white'"
                wire:click="$set('priceView', 'monthly')"
            >
                Precios mensuales
            </x-stark-button>
            <x-stark-button
                type="button"
                size="sm"
                :variant="$priceView === 'yearly' ? 'dark' : 'white'"
                wire:click="$set('priceView', 'yearly')"
            >
                Precios anuales
            </x-stark-button>
        </div>

        <label for="show_inactive_plans" class="flex items-center gap-2 text-xs font-medium text-stark-text">
            <input id="show_inactive_plans" type="checkbox" wire:model.live="showInactive" class="size-4 accent-stark-brand" />
            Mostrar planes inactivos
        </label>
    </div>

    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
        @forelse ($this->plans as $plan)
            <div
                wire:key="plan-card-{{ $plan->id }}"
                class="flex flex-col justify-between rounded-[6px] border-[2.5px] border-stark-dark bg-stark-surface shadow-brutal"
            >
                <div>
                    <div class="flex items-center justify-between gap-2 border-b-[2.5px] border-stark-dark px-4 py-3 {{ $plan->is_featured ? 'bg-stark-brand text-stark-surface' : 'bg-stark-surface2 text-stark-dark' }}">
                        <span class="font-display text-sm font-bold">{{ $plan->name }}</span>
                        <x-status-badge :variant="$plan->is_active ? 'success' : 'neutral'">
                            {{ $plan->is_active ? 'Activo' : 'Inactivo' }}
                        </x-status-badge>
                    </div>

                    <div class="space-y-4 p-4">
                        <div>
                            @if ($priceView === 'yearly')
                                <p class="font-mono text-2xl font-bold tabular-nums text-stark-dark">
                                    $ {{ number_format((float) $plan->priceForCycle(\App\Enums\BillingCycle::Yearly), 0, ',', '.') }}
                                </p>
                                <p class="text-xs text-stark-muted">{{ $plan->currency }} / año · SKU {{ $plan->fluvia_item_code_yearly ?? 'Sin SKU' }}</p>
                            @else
                                <p class="font-mono text-2xl font-bold tabular-nums text-stark-dark">
                                    $ {{ number_format((float) $plan->price_monthly_cop, 0, ',', '.') }}
                                </p>
                                <p class="text-xs text-stark-muted">{{ $plan->currency }} / mes · SKU {{ $plan->fluvia_item_code_monthly ?? 'Sin SKU' }}</p>
                            @endif
                        </div>

                        @if ($plan->description)
                            <p class="text-xs leading-relaxed text-stark-muted">{{ $plan->description }}</p>
                        @endif

                        <div class="space-y-1 rounded-sm border-2 border-stark-border bg-stark-surface2 p-3 font-mono text-[11px] tabular-nums text-stark-text">
                            <p>Usuarios: {{ $plan->max_users ?? 'Ilimitados' }}</p>
                            <p>Médicos: {{ $plan->max_professionals ?? 'Ilimitados' }}</p>
                            <p>Consultorios: {{ $plan->max_consulting_rooms ?? 'Ilimitados' }}</p>
                            <p>Prueba: {{ $plan->trial_days }}d · Gracia: {{ $plan->grace_days }}d</p>
                        </div>

                        <div class="space-y-1 text-xs">
                            @foreach ($this->availableFeatures as $featureKey => $featureLabel)
                                @php $enabled = $plan->hasFeature($featureKey); @endphp
                                <p class="{{ $enabled ? 'text-stark-text font-medium' : 'text-stark-muted line-through' }}">
                                    {{ $enabled ? '✓' : '×' }} {{ $featureLabel }}
                                </p>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="space-y-3 border-t-2 border-stark-border bg-stark-surface2/60 p-4">
                    <p class="font-mono text-xs tabular-nums text-stark-muted">
                        {{ $plan->subscriptions_count ?? 0 }} suscripciones registradas · código {{ $plan->code }}
                    </p>
                    <div class="flex flex-wrap gap-2">
                        @can('update', $plan)
                            <x-stark-button type="button" variant="white" size="sm" wire:click="startEdit({{ $plan->id }})" data-test="edit-plan-{{ $plan->id }}">
                                Editar
                            </x-stark-button>
                        @endcan
                        @can('create', \App\Models\SaasPlan::class)
                            <x-stark-button type="button" variant="white" size="sm" wire:click="startDuplicate({{ $plan->id }})">
                                Duplicar
                            </x-stark-button>
                        @endcan
                        @can('toggle', $plan)
                            <x-stark-button
                                type="button"
                                size="sm"
                                :variant="$plan->is_active ? 'danger' : 'secondary'"
                                wire:click="toggleStatus({{ $plan->id }})"
                                data-test="toggle-plan-{{ $plan->id }}"
                            >
                                {{ $plan->is_active ? 'Inactivar' : 'Activar' }}
                            </x-stark-button>
                        @endcan
                    </div>
                </div>
            </div>
        @empty
            <div class="col-span-full rounded-[6px] border-2 border-stark-dark bg-stark-surface p-8 text-center text-sm text-stark-muted">
                No hay planes SaaS registrados todavía.
            </div>
        @endforelse
    </div>
</section>
