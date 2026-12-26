<x-guest-layout>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <div class="mb-6">
        <h1 class="text-2xl font-extrabold text-light-on-surface">Masuk</h1>
        <p class="mt-1 text-sm text-light-on-surface-variant">Selamat datang kembali.</p>
    </div>

    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" placeholder="nama@email.com" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" :value="__('Kata Sandi')" />
            <x-text-input id="password" class="mt-1 block w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" placeholder="Masukkan kata sandi" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex items-center justify-between">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-gray-300 text-light-primary shadow-sm focus:ring-light-primary" name="remember">
                <span class="ms-2 text-sm text-light-on-surface-variant">{{ __('Ingat saya') }}</span>
            </label>
            @if (Route::has('password.request'))
                <a class="text-sm font-medium text-light-primary hover:underline" href="{{ route('password.request') }}">
                    {{ __('Lupa kata sandi?') }}
                </a>
            @endif
        </div>

        <button type="submit" class="btn w-full border-light-primary bg-light-primary text-light-on-primary hover:bg-light-primary-container">
            Masuk <span class="material-symbols-outlined text-[20px]" aria-hidden="true">arrow_forward</span>
        </button>
    </form>

    <div class="mt-6 flex items-center gap-3 text-xs text-light-on-surface-variant">
        <span class="h-px flex-1 bg-light-outline-variant"></span>
        <span>Belum punya akun?</span>
        <span class="h-px flex-1 bg-light-outline-variant"></span>
    </div>
    <a href="{{ route('register') }}" class="btn btn-outline mt-3 w-full border-light-primary text-light-primary hover:bg-light-primary hover:text-light-on-primary">Daftar Sekarang</a>
</x-guest-layout>
