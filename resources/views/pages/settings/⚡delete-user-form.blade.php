<?php

use Livewire\Component;

new class extends Component {}; ?>

<section class="mt-10 space-y-5 border-t-2 border-stark-border pt-8">
    <div class="space-y-1">
        <flux:heading class="font-display text-stark-dark">{{ __('Delete account') }}</flux:heading>
        <flux:subheading class="text-stark-muted">{{ __('Delete your account and all of its resources') }}</flux:subheading>
    </div>

    <flux:modal.trigger name="confirm-user-deletion">
        <x-stark-button variant="danger" data-test="delete-user-button">
            {{ __('Delete account') }}
        </x-stark-button>
    </flux:modal.trigger>

    <livewire:pages::settings.delete-user-modal />
</section>
