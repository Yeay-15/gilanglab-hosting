{{-- Menu akun di header dashboard: profile, pengaturan tema (Terang/Gelap/Auto), dan logout. --}}
<div class="relative"
     x-data="{ open: false, mode: window.gilangThemeMode ? window.gilangThemeMode() : 'auto' }"
     @gilang-theme-changed.window="mode = $event.detail"
     @click.outside="open = false"
     @keydown.escape.window="open = false">

    <button type="button" @click="open = ! open" aria-label="Menu akun" :aria-expanded="open"
            class="flex h-10 items-center gap-2 rounded-full border border-light-outline-variant bg-light-surface-container-lowest pl-1.5 pr-3 text-sm font-semibold text-light-on-surface shadow-sm transition hover:border-light-primary dark:border-dark-outline-variant dark:bg-dark-surface-container dark:text-dark-on-surface dark:hover:border-dark-primary">
        <span class="flex h-7 w-7 items-center justify-center rounded-full bg-light-secondary-container text-light-primary dark:bg-dark-secondary-container dark:text-dark-primary">
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">person</span>
        </span>
        <span class="hidden max-w-[130px] truncate sm:inline">{{ Auth::user()->name }}</span>
        <span class="material-symbols-outlined text-[18px] transition" :class="open ? 'rotate-180' : ''" aria-hidden="true">expand_more</span>
    </button>

    <div x-show="open" x-cloak x-transition.origin.top.right
         class="absolute right-0 top-full z-50 mt-3 w-72 overflow-hidden rounded-2xl border border-light-outline-variant bg-light-surface-container-lowest shadow-xl dark:border-dark-outline-variant dark:bg-dark-surface-container">

        <div class="flex items-center gap-3 p-4">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-light-secondary-container text-light-primary dark:bg-dark-secondary-container dark:text-dark-primary">
                <span class="material-symbols-outlined text-[22px]" aria-hidden="true">person</span>
            </span>
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-light-on-surface dark:text-dark-on-surface">{{ Auth::user()->name }}</p>
                <p class="truncate text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ Auth::user()->email }}</p>
            </div>
        </div>

        <div class="border-t border-light-outline-variant p-2 dark:border-dark-outline-variant">
            <a href="{{ route('profile.edit') }}"
               class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-light-on-surface transition hover:bg-light-surface-container-low dark:text-dark-on-surface dark:hover:bg-dark-surface-container-high">
                <span class="material-symbols-outlined text-[20px]" aria-hidden="true">manage_accounts</span> Profile
            </a>
        </div>

        <div class="border-t border-light-outline-variant p-3 dark:border-dark-outline-variant">
            <p class="px-1 text-xs font-semibold uppercase tracking-wider text-light-on-surface-variant dark:text-dark-on-surface-variant">Tampilan</p>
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

        <div class="border-t border-light-outline-variant p-2 dark:border-dark-outline-variant">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                        class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-light-error transition hover:bg-light-error-container dark:text-dark-error dark:hover:bg-dark-error-container/40">
                    <span class="material-symbols-outlined text-[20px]" aria-hidden="true">logout</span> Log Out
                </button>
            </form>
        </div>
    </div>
</div>
