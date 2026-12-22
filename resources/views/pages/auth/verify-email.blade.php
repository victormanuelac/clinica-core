<x-layouts::auth :title="__('Email verification')">
    <div class="flex flex-col gap-6">
        <p class="text-center text-sm text-stark-text">
            {{ __('Please verify your email address by clicking on the link we just emailed to you.') }}
        </p>

        @if (session('status') == 'verification-link-sent')
            <p class="text-center text-sm font-semibold text-stark-success">
                {{ __('A new verification link has been sent to the email address you provided during registration.') }}
            </p>
        @endif

        <div class="flex flex-col gap-3">
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <x-stark-button type="submit" variant="brand" class="w-full">
                    {{ __('Resend verification email') }}
                </x-stark-button>
            </form>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-stark-button variant="white" type="submit" class="w-full" data-test="logout-button">
                    {{ __('Log out') }}
                </x-stark-button>
            </form>
        </div>
    </div>
</x-layouts::auth>
