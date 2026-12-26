<x-guest-layout>
    <div class="mb-5">
        <h1 class="text-2xl font-extrabold text-light-on-surface dark:text-dark-on-surface">Daftar Akun</h1>
        <p class="mt-1 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">Buat akun untuk mulai deploy aplikasi Laravel pertamamu.</p>
    </div>

    <form method="POST" action="{{ route('register') }}" class="space-y-3">
        @csrf

        <div>
            <x-input-label for="name" :value="__('Nama')" />
            <x-text-input id="name" class="mt-1 block w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" placeholder="Nama lengkap kamu" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autocomplete="username" placeholder="nama@email.com" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" :value="__('Kata Sandi')" />
            <x-text-input id="password" class="mt-1 block w-full"
                            type="password"
                            name="password"
                            required autocomplete="new-password" placeholder="Minimal 8 karakter" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password_confirmation" :value="__('Konfirmasi Kata Sandi')" />
            <x-text-input id="password_confirmation" class="mt-1 block w-full"
                            type="password"
                            name="password_confirmation" required autocomplete="new-password" placeholder="Ulangi kata sandi" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <button type="submit" class="btn w-full border-light-primary bg-light-primary text-light-on-primary hover:bg-light-primary-container">
            Daftar <span class="material-symbols-outlined text-[20px]" aria-hidden="true">arrow_forward</span>
        </button>
    </form>

    <p class="mt-5 text-center text-sm text-light-on-surface-variant">
        Sudah punya akun?
        <a href="{{ route('login') }}" class="font-semibold text-light-primary hover:underline">{{ __('Masuk di sini') }}</a>
    </p>
</x-guest-layout>
