{{-- Aksi header publik: menu ikon orang (Masuk/Daftar + pengaturan tampilan) + CTA rounded. --}}
<div class="relative flex items-center gap-2"
     x-data="{ open: false, mode: window.gilangThemeMode ? window.gilangThemeMode() : 'auto' }"
     @gilang-theme-changed.window="mode = $event.detail"
     @click.outside="open = false"
     @keydown.escape.window="open = false">

    <button type="button" @click="open = ! open" aria-label="Menu akun dan tampilan" :aria-expanded="open"
            class="flex h-10 w-10 items-center justify-center rounded-full border border-light-outline-variant bg-light-surface-container-lowest text-light-on-surface shadow-sm transition hover:border-light-primary hover:text-light-primary dark:border-dark-outline-variant dark:bg-dark-surface-container dark:text-dark-on-surface dark:hover:border-dark-primary dark:hover:text-dark-primary">
        <span class="material-symbols-outlined text-[22px]" aria-hidden="true">person</span>
    </button>

    <div x-show="open" x-cloak x-transition.origin.top.right
         class="absolute right-0 top-full z-50 mt-3 w-72 overflow-hidden rounded-2xl border border-light-outline-variant bg-light-surface-container-lowest shadow-xl dark:border-dark-outline-variant dark:bg-dark-surface-container sm:w-80">

        <div class="p-4">
            <div class="flex justify-center">
                <span class="flex h-12 w-12 items-center justify-center rounded-full bg-light-surface-container-low text-light-on-surface dark:bg-dark-surface-container-high dark:text-dark-on-surface">
                    <span class="material-symbols-outlined text-[26px]" aria-hidden="true">person</span>
                </span>
            </div>

            @auth
                <p class="mt-3 text-center font-semibold text-light-on-surface dark:text-dark-on-surface">{{ Auth::user()->name }}</p>
                <p class="mt-0.5 text-center text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ Auth::user()->email }}</p>
                <div class="mt-4 grid grid-cols-2 gap-2">
                    <a href="{{ route('dashboard') }}" class="inline-flex items-center justify-center rounded-xl bg-light-primary px-4 py-2.5 text-sm font-semibold text-light-on-primary transition hover:bg-light-primary-container dark:bg-dark-primary dark:text-dark-on-primary dark:hover:bg-dark-primary-container">Dashboard</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="inline-flex w-full items-center justify-center rounded-xl border border-light-outline-variant bg-light-surface-container-lowest px-4 py-2.5 text-sm font-semibold text-light-on-surface transition hover:bg-light-surface-container-low dark:border-dark-outline-variant dark:bg-dark-surface-container dark:text-dark-on-surface dark:hover:bg-dark-surface-container-high">Keluar</button>
                    </form>
                </div>
            @else
                <p class="mt-3 text-center text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">Masuk untuk mulai deploy dan mengelola project Laravel kamu.</p>
                <div class="mt-4 grid grid-cols-2 gap-2">
                    <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-xl bg-light-primary px-4 py-2.5 text-sm font-semibold text-light-on-primary transition hover:bg-light-primary-container dark:bg-dark-primary dark:text-dark-on-primary dark:hover:bg-dark-primary-container">Masuk</a>
                    <a href="{{ route('register') }}" class="inline-flex items-center justify-center rounded-xl border border-light-outline-variant bg-light-surface-container-lowest px-4 py-2.5 text-sm font-semibold text-light-on-surface transition hover:bg-light-surface-container-low dark:border-dark-outline-variant dark:bg-dark-surface-container dark:text-dark-on-surface dark:hover:bg-dark-surface-container-high">Daftar</a>
                </div>
            @endauth
        </div>

        <div class="border-t border-light-outline-variant p-4 dark:border-dark-outline-variant">
            <p class="text-xs font-semibold uppercase tracking-wider text-light-on-surface-variant dark:text-dark-on-surface-variant">Tampilan</p>
            <div class="mt-2 grid grid-cols-3 gap-1 rounded-xl bg-light-surface-container-low p-1 dark:bg-dark-surface-container-low">
                <button type="button" @click="setGilangTheme('light'); mode = 'light'"
                        :class="mode === 'light' ? 'bg-light-surface-container-lowest text-light-primary shadow-sm dark:bg-dark-surface-container-high dark:text-dark-primary' : 'text-light-on-surface-variant hover:text-light-on-surface dark:text-dark-on-surface-variant dark:hover:text-dark-on-surface'"
                        class="inline-flex items-center justify-center gap-1 rounded-lg px-2 py-2 text-xs font-semibold transition">
                    <span class="material-symbols-outlined text-[17px]" aria-hidden="true">light_mode</span> Terang
                </button>
                <button type="button" @click="setGilangTheme('dark'); mode = 'dark'"
                        :class="mode === 'dark' ? 'bg-light-surface-container-lowest text-light-primary shadow-sm dark:bg-dark-surface-container-high dark:text-dark-primary' : 'text-light-on-surface-variant hover:text-light-on-surface dark:text-dark-on-surface-variant dark:hover:text-dark-on-surface'"
                        class="inline-flex items-center justify-center gap-1 rounded-lg px-2 py-2 text-xs font-semibold transition">
                    <span class="material-symbols-outlined text-[17px]" aria-hidden="true">dark_mode</span> Gelap
                </button>
                <button type="button" @click="setGilangTheme('auto'); mode = 'auto'"
                        :class="mode === 'auto' ? 'bg-light-surface-container-lowest text-light-primary shadow-sm dark:bg-dark-surface-container-high dark:text-dark-primary' : 'text-light-on-surface-variant hover:text-light-on-surface dark:text-dark-on-surface-variant dark:hover:text-dark-on-surface'"
                        class="inline-flex items-center justify-center gap-1 rounded-lg px-2 py-2 text-xs font-semibold transition">
                    <span class="material-symbols-outlined text-[17px]" aria-hidden="true">computer</span> Auto
                </button>
            </div>
        </div>
    </div>

    @auth
        <a href="{{ route('dashboard') }}" class="btn rounded-full border-light-primary bg-light-primary px-5 text-light-on-primary hover:bg-light-primary-container">Mulai Deploy</a>
    @else
        <a href="{{ route('register') }}" class="btn rounded-full border-light-primary bg-light-primary px-5 text-light-on-primary hover:bg-light-primary-container">Mulai Deploy</a>
    @endauth
</div>
