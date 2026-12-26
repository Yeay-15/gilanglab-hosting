<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.theme-init')
        <meta name="csrf-token" content="{{ csrf_token() }}">

                <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/logo-icon.png') }}">
    <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts dimuat dari resources/css/app.css (Outfit + Spline Sans Mono + Material Symbols, desain Stitch) -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased text-light-on-surface dark:text-dark-on-surface">
        <div class="min-h-screen bg-light-surface-container-low dark:bg-dark-surface-container-lowest flex">
            {{-- Sidebar desktop (desain Stitch Client Dashboard) --}}
            <aside class="hidden lg:flex w-64 min-h-screen shrink-0 flex-col justify-between gap-6 border-r border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container p-6">
                <div class="flex flex-col gap-6">
                    <a href="{{ url('/') }}" class="shrink-0">
                        <x-brand-logo class="h-11 w-auto" />
                    </a>

                    <nav aria-label="Menu utama" class="flex flex-col gap-1">
                        @php
                            $sideLinks = [
                                ['route' => 'dashboard', 'icon' => 'dashboard', 'label' => 'Dashboard', 'active' => request()->routeIs('dashboard')],
                                ['route' => 'projects.index', 'icon' => 'deployed_code', 'label' => 'Projects', 'active' => request()->routeIs('projects.*')],
                                ['route' => 'plans.index', 'icon' => 'sell', 'label' => 'Plans', 'active' => request()->routeIs('plans.*')],
                                ['route' => 'subscriptions.index', 'icon' => 'receipt_long', 'label' => 'Subscriptions', 'active' => request()->routeIs('subscriptions.*')],
                                ['route' => 'docs', 'icon' => 'menu_book', 'label' => 'Dokumentasi', 'active' => request()->routeIs('docs')],
                            ];
                            if (Auth::user()?->isAdmin()) {
                                $sideLinks[] = ['route' => 'admin.dashboard', 'icon' => 'admin_panel_settings', 'label' => 'Admin', 'active' => request()->routeIs('admin.*')];
                            }
                        @endphp
                        @foreach ($sideLinks as $link)
                            <a href="{{ route($link['route']) }}"
                               class="flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium whitespace-nowrap {{ $link['active'] ? 'bg-light-secondary-container dark:bg-dark-secondary-container text-light-on-secondary-container dark:text-dark-on-secondary-container' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-low' }}">
                                <span class="material-symbols-outlined text-[20px]" aria-hidden="true">{{ $link['icon'] }}</span>
                                <span>{{ $link['label'] }}</span>
                            </a>
                        @endforeach
                    </nav>
                </div>

                <div class="flex flex-col gap-1 border-t border-light-outline-variant dark:border-dark-outline-variant pt-4">
                    <div class="mb-1">
                        @include('components.theme-toggle')
                    </div>
                    <p class="font-medium text-sm">{{ Auth::user()?->name }}</p>
                    <p class="font-mono text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ Auth::user()?->email }}</p>
                    <form method="POST" action="{{ route('logout') }}" class="mt-2">
                        @csrf
                        <button class="flex items-center gap-2 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant hover:text-light-primary">
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">logout</span> Log Out
                        </button>
                    </form>
                </div>
            </aside>

            <div class="flex min-w-0 flex-1 flex-col">
                @include('layouts.navigation')

                <!-- Page Heading -->
                @isset($header)
                    <header class="border-b border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container">
                        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                            {{ $header }}
                        </div>
                    </header>
                @endisset

                <!-- Page Content -->
                <main class="flex-1">
                    {{ $slot }}
                </main>
            </div>
        </div>
    </body>
</html>
