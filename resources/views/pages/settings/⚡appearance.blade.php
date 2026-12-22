<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Appearance settings')] class extends Component {
    //
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Appearance settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Appearance')" :subheading="__('Sistema visual Stark Sand activo')">
        <div class="space-y-4">
            <div class="rounded-[6px] border-2 border-stark-dark bg-stark-surface2 p-4 shadow-brutal-sm">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="font-display text-sm font-bold text-stark-dark">Tema claro único: Stark Sand</p>
                        <p class="mt-1 text-sm text-stark-muted">
                            Superficies arena y crema de alto contraste optimizadas para lectura clínica prolongada en consultorios.
                        </p>
                    </div>
                    <x-status-badge variant="success">Activo</x-status-badge>
                </div>
            </div>
        </div>
    </x-pages::settings.layout>
</section>
