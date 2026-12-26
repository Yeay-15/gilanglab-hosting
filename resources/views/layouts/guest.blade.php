<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.theme-init')
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-light-on-surface dark:text-dark-on-surface antialiased bg-light-surface-container-low dark:bg-dark-surface-container-lowest">
        <div class="flex min-h-screen flex-col">
            {{-- Top bar --}}
            <header class="mx-auto flex w-full max-w-7xl items-center justify-between px-4 py-4 sm:px-6 lg:px-8">
                <a href="{{ url('/') }}" class="shrink-0">
                    <x-brand-logo class="h-10 w-auto" />
                </a>
                <nav class="flex items-center gap-5 text-sm font-medium text-light-on-surface-variant dark:text-dark-on-surface-variant">
                    <a href="{{ route('docs') }}" class="hover:text-light-primary dark:hover:text-dark-primary">Panduan</a>
                    <a href="{{ url('/#faq') }}" class="hover:text-light-primary dark:hover:text-dark-primary">FAQ</a>
                    @include('components.theme-toggle')
                </nav>
            </header>

            {{-- Split: branding kiri · form kanan (gaya referensi PFseries, warna tema GilangLab) --}}
            <main class="mx-auto grid w-full max-w-7xl flex-1 items-center gap-12 px-4 py-10 sm:px-6 lg:grid-cols-2 lg:px-8">
                <section class="hidden lg:block">
                    <x-brand-logo variant="main" alt="" class="w-full max-w-md" />
                    <h1 class="mt-6 text-4xl font-extrabold leading-tight">
                        Deploy Laravel kamu,<br>
                        <span class="text-light-primary dark:text-dark-primary">tanpa ribet urus server.</span>
                    </h1>
                    <p class="mt-4 max-w-md text-light-on-surface-variant dark:text-dark-on-surface-variant">
                        Hubungkan repo Git, kami build &amp; deploy otomatis ke container terisolasi
                        lengkap dengan MariaDB, HTTPS subdomain gratis, dan dashboard .env, log, dan domain.
                    </p>
                    <div class="mt-6 flex flex-wrap gap-2 text-xs font-semibold">
                        <span class="rounded-full bg-light-primary/10 dark:bg-brand-purple/20 px-3 py-1 text-light-primary dark:text-dark-primary">Auto-deploy webhook</span>
                        <span class="rounded-full bg-brand-blue/10 px-3 py-1 text-light-secondary dark:bg-brand-blue/20 dark:text-brand-blue">PHP 8.3 / 8.4</span>
                        <span class="rounded-full bg-brand-tosca/10 px-3 py-1 text-success dark:bg-brand-tosca/20 dark:text-brand-tosca">Rollback 1-klik</span>
                        <span class="rounded-full bg-brand-amber/15 px-3 py-1 text-warning dark:bg-brand-amber/20 dark:text-brand-amber">Backup R2</span>
                    </div>
                    <a href="{{ route('docs') }}" class="mt-8 flex max-w-md items-center gap-4 rounded-2xl border border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container p-4 shadow-sm transition hover:border-light-primary/50">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-light-secondary-container dark:bg-dark-secondary-container text-light-primary dark:text-dark-primary">
                            <span class="material-symbols-outlined" aria-hidden="true">menu_book</span>
                        </span>
                        <span class="flex-1">
                            <span class="block font-semibold">Baru di GilangLab?</span>
                            <span class="block text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">Pelajari cara deploy dalam 4 langkah di dokumentasi.</span>
                        </span>
                        <span class="material-symbols-outlined text-light-primary dark:text-dark-primary" aria-hidden="true">arrow_forward</span>
                    </a>
                </section>

                <section class="w-full">
                    <div class="lg:hidden mb-6 text-center">
                        <x-brand-logo variant="main" class="mx-auto w-full max-w-[240px]" />
                    </div>
                    <div class="mx-auto w-full max-w-md overflow-hidden rounded-3xl border border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container shadow-md">
                        <div class="brand-gradient h-1.5 w-full"></div>
                        <div class="px-6 py-6 sm:px-8">
                            {{ $slot }}
                        </div>
                    </div>
                </section>
            </main>

            <footer class="border-t border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container">
                <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 px-4 py-4 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant sm:px-6 lg:px-8">
                    <span>© {{ date('Y') }} GilangLab Hosting</span>
                    <span class="font-mono text-xs">panel.gilanglab.web.id</span>
                </div>
            </footer>
        </div>
    </body>
</html>
