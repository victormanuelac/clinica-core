<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                Aprovisionar nueva clínica
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Crea el tenant aislado, asigna el plan SaaS, siembra los 6 roles Spatie teams y genera el Administrador IPS inicial
            </p>
        </div>

        <x-stark-button :href="route('landlord.tenants.index')" wire:navigate variant="white" size="sm">
            <flux:icon.arrow-left class="size-4" />
            Volver al listado
        </x-stark-button>
    </div>

    <x-stark-validation-summary />

    <form wire:submit="provisionTenant" class="grid gap-6 xl:grid-cols-12">
        <div class="space-y-6 xl:col-span-8">
            <x-stark-card>
                <x-slot:header>
                    <span class="font-display text-sm font-bold">1 · Identidad institucional y subdominio</span>
                </x-slot:header>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <x-stark-input name="name" wire:model="name" label="Nombre comercial de la IPS o consultorio" placeholder="Clínica San Lucas IPS" required />
                    </div>
                    <x-stark-input name="nit" wire:model="nit" label="NIT institucional con DV" placeholder="901554820-6" required />
                    <x-stark-input name="reps_code" wire:model="reps_code" label="Código REPS (12 dígitos, opcional)" placeholder="050010998877" />
                    <x-stark-input name="subdomain" wire:model.live.debounce.200ms="subdomain" label="Subdominio único" placeholder="sanlucas" required />
                    <div class="flex flex-col justify-end">
                        <div class="flex items-center justify-between gap-2 rounded-sm border-2 border-stark-dark bg-stark-surface2 px-3 py-2 text-xs">
                            <span class="truncate font-mono text-stark-dark">
                                {{ $subdomain !== '' ? $subdomain : 'subdominio' }}.{{ config('tenancy.base_domain') }}
                            </span>
                            <x-status-badge :variant="$this->subdomainStatus['available'] ? 'success' : 'warning'">
                                {{ $this->subdomainStatus['message'] }}
                            </x-status-badge>
                        </div>
                    </div>
                    <x-stark-input name="city" wire:model="city" label="Ciudad" placeholder="Medellín" />
                    <x-stark-input name="contact_phone" wire:model="contact_phone" label="Teléfono de contacto" placeholder="300 555 0199" />
                    <x-stark-input name="contact_name" wire:model="contact_name" label="Responsable de cuenta (opcional)" placeholder="Dra. Laura Patiño" />
                    <x-stark-input name="contact_email" type="email" wire:model="contact_email" label="Correo institucional" placeholder="gerencia@sanlucas.co" />
                    <div class="sm:col-span-2">
                        <x-stark-input name="billing_email" type="email" wire:model="billing_email" label="Correo de facturación electrónica (Fluvia DIAN)" placeholder="contabilidad@sanlucas.co" />
                    </div>
                </div>
            </x-stark-card>

            <x-stark-card>
                <x-slot:header>
                    <span class="font-display text-sm font-bold">2 · Plan SaaS, ciclo de cobro y activación</span>
                </x-slot:header>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-stark-select name="saas_plan_id" wire:model.live="saas_plan_id" label="Plan SaaS" required>
                        <option value="">Seleccione un plan</option>
                        @foreach ($this->activePlans as $plan)
                            <option value="{{ $plan->id }}">
                                {{ $plan->name }} · $ {{ number_format((float) $plan->price_monthly_cop, 0, ',', '.') }}/mes
                            </option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-select name="billing_cycle" wire:model.live="billing_cycle" label="Ciclo de facturación" required>
                        @foreach (\App\Enums\BillingCycle::cases() as $cycle)
                            <option value="{{ $cycle->value }}">{{ $cycle->label() }}</option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-select name="billing_mode" wire:model.live="billing_mode" label="Modalidad de facturación" required>
                        @foreach (\App\Enums\BillingMode::cases() as $mode)
                            <option value="{{ $mode->value }}">{{ $mode->label() }}</option>
                        @endforeach
                    </x-stark-select>

                    <x-stark-select name="activation_mode" wire:model.live="activation_mode" label="Estado de activación inicial" required>
                        <option value="trial">Iniciar en prueba gratuita</option>
                        <option value="pending_payment">Pendiente de pago inicial en Fluvia (bloqueado hasta pagar)</option>
                        <option value="immediate">Activar de inmediato</option>
                    </x-stark-select>

                    <x-stark-input name="price_agreed_cop" type="number" min="0" step="1000" wire:model="price_agreed_cop" label="Precio pactado snapshot (COP)" />
                    <x-stark-input name="trial_days" type="number" min="0" wire:model="trial_days" label="Días de prueba" required />
                    <x-stark-input name="grace_days_override" type="number" min="0" wire:model="grace_days_override" label="Override días de gracia (opcional)" />
                    <x-stark-input name="timezone" wire:model="timezone" label="Zona horaria" required />

                    <label for="create_auto_suspend" class="flex items-center gap-2 self-end pb-2 text-xs font-medium text-stark-text">
                        <input id="create_auto_suspend" type="checkbox" wire:model="auto_suspend" class="size-4 accent-stark-brand" />
                        Auto-suspensión tras días de gracia
                    </label>
                </div>
            </x-stark-card>

            <x-stark-card>
                <x-slot:header>
                    <span class="font-display text-sm font-bold">3 · Administrador IPS inicial</span>
                </x-slot:header>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-stark-input name="admin_name" wire:model="admin_name" label="Nombre completo del administrador" placeholder="Dra. Laura Patiño" required />
                    <x-stark-input name="admin_email" type="email" wire:model="admin_email" label="Correo corporativo de acceso" placeholder="direccion@sanlucas.co" required />
                    <div class="sm:col-span-2">
                        <label for="internal_notes" class="mb-1 block font-display text-xs font-bold text-stark-dark">
                            Notas internas del operador (solo visibles en Landlord)
                        </label>
                        <textarea
                            id="internal_notes"
                            rows="2"
                            wire:model="internal_notes"
                            placeholder="Acuerdos comerciales, fecha de migración o detalles de onboarding..."
                            class="w-full rounded-sm border-2 border-stark-border bg-stark-surface px-3 py-2 text-xs text-stark-text focus-visible:border-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                        ></textarea>
                    </div>
                </div>
            </x-stark-card>
        </div>

        <div class="xl:col-span-4">
            <div class="sticky top-6 rounded-[6px] border-[2.5px] border-stark-dark bg-stark-surface shadow-brutal">
                <div class="border-b-[2.5px] border-stark-dark bg-stark-dark px-5 py-3 text-stark-surface">
                    <p class="font-display text-sm font-bold">Resumen de aprovisionamiento</p>
                </div>

                <div class="space-y-4 p-5 text-xs">
                    <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-3">
                        <p class="text-stark-muted">Portal de la clínica</p>
                        <p class="mt-1 font-mono text-sm font-bold text-stark-dark">
                            {{ $subdomain !== '' ? $subdomain : 'subdominio' }}.{{ config('tenancy.base_domain') }}
                        </p>
                    </div>

                    <ul class="space-y-1.5 text-stark-text">
                        <li>✓ Aislamiento multi-tenant (`BelongsToTenant`)</li>
                        <li>✓ 6 roles clínicos Spatie teams sembrados</li>
                        <li>✓ Ajustes de agenda por defecto creados</li>
                        <li>✓ Snapshot de precio pactado en suscripción</li>
                        <li>✓ Contraseña de 24 caracteres mostrada una sola vez</li>
                        <li>✓ Evento registrado en bitácora inmutable Landlord</li>
                    </ul>

                    <div class="flex flex-col gap-2 pt-2">
                        <x-stark-button type="submit" variant="brand" class="w-full justify-center" data-test="submit-provision-tenant">
                            Aprovisionar clínica
                        </x-stark-button>
                        <x-stark-button :href="route('landlord.tenants.index')" wire:navigate variant="white" class="w-full justify-center">
                            Cancelar
                        </x-stark-button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</section>
