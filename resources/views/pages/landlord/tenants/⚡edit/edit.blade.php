<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-[2.5px] border-stark-dark pb-4">
        <div>
            {{-- unslop-anything-ignore heavy-weight --}}
            <h1 class="font-display text-2xl font-black tracking-tight text-stark-dark sm:text-3xl">
                Editar clínica · {{ $tenant->name }}
            </h1>
            <p class="mt-1 text-sm text-stark-muted">
                Actualiza información institucional, REPS, correo de facturación Fluvia y notas internas
            </p>
        </div>

        <x-stark-button :href="route('landlord.tenants.show', ['tenant' => $tenant])" wire:navigate variant="white" size="sm">
            Volver a la ficha 360°
        </x-stark-button>
    </div>

    <x-stark-validation-summary />

    <x-stark-card>
        <form wire:submit="save" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div class="sm:col-span-2">
                <x-stark-input name="name" wire:model="name" label="Nombre comercial" required />
            </div>
            <x-stark-input name="nit" wire:model="nit" label="NIT institucional" required />
            <x-stark-input name="reps_code" wire:model="reps_code" label="Código REPS (12 dígitos)" />
            <x-stark-input name="timezone" wire:model="timezone" label="Zona horaria" required />
            <x-stark-input name="city" wire:model="city" label="Ciudad" />

            <x-stark-input name="contact_name" wire:model="contact_name" label="Responsable de cuenta" />
            <x-stark-input name="contact_email" type="email" wire:model="contact_email" label="Correo institucional" />
            <x-stark-input name="billing_email" type="email" wire:model="billing_email" label="Correo facturación Fluvia" />
            <x-stark-input name="contact_phone" wire:model="contact_phone" label="Teléfono" />

            <div class="rounded-sm border-2 border-stark-border bg-stark-surface2 p-3 sm:col-span-2 lg:col-span-3">
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-stark-input name="subdomain" wire:model="subdomain" label="Subdominio" :disabled="! $allow_subdomain_change" required />
                    <label for="allow_subdomain_change_chk" class="flex items-center gap-2 self-end pb-2 text-xs font-medium text-stark-text">
                        <input id="allow_subdomain_change_chk" type="checkbox" wire:model.live="allow_subdomain_change" class="size-4 accent-stark-brand" />
                        Habilitar cambio de subdominio (requiere actualizar callback OAuth de Google Calendar)
                    </label>
                </div>
            </div>

            <div class="sm:col-span-2 lg:col-span-3">
                <label for="edit_internal_notes" class="mb-1 block font-display text-xs font-bold text-stark-dark">
                    Notas internas (solo visibles en Landlord)
                </label>
                <textarea
                    id="edit_internal_notes"
                    rows="3"
                    wire:model="internal_notes"
                    class="w-full rounded-sm border-2 border-stark-border bg-stark-surface px-3 py-2 text-xs text-stark-text focus-visible:border-stark-dark focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-stark-dark"
                ></textarea>
            </div>

            <div class="flex justify-end gap-3 sm:col-span-2 lg:col-span-3">
                <x-stark-button :href="route('landlord.tenants.show', ['tenant' => $tenant])" wire:navigate variant="white">
                    Cancelar
                </x-stark-button>
                <x-stark-button type="submit" variant="brand" data-test="submit-edit-tenant">
                    Guardar cambios
                </x-stark-button>
            </div>
        </form>
    </x-stark-card>
</section>
