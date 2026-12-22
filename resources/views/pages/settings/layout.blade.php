<div class="flex items-start gap-6 max-md:flex-col">
    <div class="w-full pb-4 md:w-[220px]">
        <flux:navlist aria-label="{{ __('Settings') }}">
            <flux:navlist.item :href="route('profile.edit')" :current="request()->routeIs('profile.edit')" wire:navigate>{{ __('Profile') }}</flux:navlist.item>
            <flux:navlist.item :href="route('security.edit')" :current="request()->routeIs('security.edit')" wire:navigate>{{ __('Security') }}</flux:navlist.item>
            <flux:navlist.item :href="route('appearance.edit')" :current="request()->routeIs('appearance.edit')" wire:navigate>{{ __('Appearance') }}</flux:navlist.item>
        </flux:navlist>
    </div>

    <flux:separator class="md:hidden" />

    <div class="flex-1 self-stretch">
        <x-stark-card>
            <h2 class="font-display text-lg font-bold text-stark-dark">{{ $heading ?? '' }}</h2>
            <p class="mt-1 text-sm text-stark-muted">{{ $subheading ?? '' }}</p>

            <div class="mt-5 w-full max-w-lg">
                {{ $slot }}
            </div>
        </x-stark-card>
    </div>
</div>
