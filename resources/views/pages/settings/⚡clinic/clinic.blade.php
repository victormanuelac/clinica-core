<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">Configuración de la clínica</flux:heading>

    <x-pages::settings.layout heading="Clínica" subheading="Reglas que aplican a toda la clínica">
        <form wire:submit="save" class="space-y-5">
            <fieldset class="space-y-3">
                <legend class="font-display text-sm font-bold text-stark-dark">Honorarios de especialistas visitantes</legend>

                <label class="flex items-start gap-2.5 rounded-[6px] border-2 border-stark-border bg-stark-bg p-3 text-sm text-stark-text">
                    <input
                        type="checkbox"
                        wire:model="visit_fee_includes_medications"
                        aria-describedby="visit-fee-help"
                        class="mt-0.5 h-4 w-4 rounded-xs border-2 border-stark-dark text-stark-brand focus:ring-stark-dark"
                        data-test="visit-fee-includes-medications"
                    />
                    <span>
                        <strong class="block font-display text-stark-dark">Incluir los medicamentos en el porcentaje</strong>
                        <span class="text-stark-muted">Desactivado: el porcentaje se calcula solo sobre consultas y procedimientos.</span>
                    </span>
                </label>

                <div id="visit-fee-help" class="space-y-1 text-xs text-stark-muted">
                    <p>Ejemplo con consulta de $100.000, medicamentos por $50.000 y un 60 %: el especialista recibe $60.000 sin medicamentos o $90.000 con ellos.</p>
                    <p>Aplica a las visitas que se liquiden desde ahora. No cambia las ya liquidadas ni a quienes cobran tarifa fija.</p>
                </div>
            </fieldset>

            <x-stark-button type="submit" variant="brand" data-test="save-clinic-settings">Guardar</x-stark-button>
        </form>
    </x-pages::settings.layout>
</section>
