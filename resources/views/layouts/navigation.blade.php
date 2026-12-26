<nav x-data="{ open: false }" class="bg-light-surface-container-lowest dark:bg-dark-surface-container border-b border-light-outline-variant dark:border-dark-outline-variant">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-2">
                        <img src="{{ asset('images/logo-icon.png') }}" alt="GilangLab" class="h-9 w-9 object-contain" />
                        <span class="font-bold text-light-on-surface dark:text-dark-on-surface lg:hidden">GilangLab<span class="text-light-primary dark:text-dark-primary">Hosting</span></span>
                    </a>
                </div>

                <!-- Navigation Links (desktop memakai sidebar di layouts/app) -->
                <div class="hidden space-x-8 sm:-my-px sm:ms-10 md:flex lg:hidden">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        {{ __('Dashboard') }}
                    </x-nav-link>
                    <x-nav-link :href="route('projects.index')" :active="request()->routeIs('projects.*')">
                        {{ __('Projects') }}
                    </x-nav-link>
                    <x-nav-link :href="route('plans.index')" :active="request()->routeIs('plans.*')">
                        {{ __('Plans') }}
                    </x-nav-link>
                    <x-nav-link :href="route('subscriptions.index')" :active="request()->routeIs('subscriptions.*')">
                        {{ __('Subscriptions') }}
                    </x-nav-link>
                    @if (Auth::user()?->isAdmin())
                        <x-nav-link :href="route('admin.dashboard')" :active="request()->routeIs('admin.*')">
                            {{ __('Admin') }}
                        </x-nav-link>
                    @endif
                </div>
            </div>

            <!-- Menu akun: profile, tema, logout -->
            <div class="flex items-center">
                <x-user-menu />
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center rounded-xl p-2 text-light-on-surface-variant transition duration-150 ease-in-out hover:bg-light-surface-container-low hover:text-light-on-surface focus:bg-light-surface-container-low focus:outline-none dark:text-dark-on-surface-variant dark:hover:bg-dark-surface-container-high dark:hover:text-dark-on-surface dark:focus:bg-dark-surface-container-high">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('projects.index')" :active="request()->routeIs('projects.*')">
                {{ __('Projects') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('plans.index')" :active="request()->routeIs('plans.*')">
                {{ __('Plans') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('subscriptions.index')" :active="request()->routeIs('subscriptions.*')">
                {{ __('Subscriptions') }}
            </x-responsive-nav-link>
            @if (Auth::user()?->isAdmin())
                <x-responsive-nav-link :href="route('admin.dashboard')" :active="request()->routeIs('admin.*')">
                    {{ __('Admin') }}
                </x-responsive-nav-link>
            @endif
        </div>

        <!-- Responsive Settings Options -->
        <div class="border-t border-light-outline-variant pt-4 pb-1 dark:border-dark-outline-variant">
            <div class="px-4">
                <div class="text-base font-medium text-light-on-surface dark:text-dark-on-surface">{{ Auth::user()->name }}</div>
                <div class="text-sm font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
