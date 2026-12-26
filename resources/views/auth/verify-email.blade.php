<x-guest-layout>
    <div class="mb-4 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">
        {{ __('Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn\'t receive the email, we will gladly send you another.') }}
    </div>

    @if (session('status') == 'verification-link-sent')
        <div class="mb-4 font-medium text-sm text-success dark:text-emerald-300">
            {{ __('A new verification link has been sent to the email address you provided during registration.') }}
        </div>
    @endif

    <div class="mt-4 flex items-center justify-between">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <div>
                <x-primary-button>
                    {{ __('Resend Verification Email') }}
                </x-primary-button>
            </div>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="rounded-md text-sm text-light-on-surface-variant underline hover:text-light-on-surface focus:outline-none focus:ring-2 focus:ring-light-primary/40 focus:ring-offset-2 dark:text-dark-on-surface-variant dark:hover:text-dark-on-surface">
                {{ __('Log Out') }}
            </button>
        </form>
    </div>
</x-guest-layout>
