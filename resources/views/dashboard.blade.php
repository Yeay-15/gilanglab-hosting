<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-light-on-surface dark:text-dark-on-surface leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <p class="text-lg font-semibold">Halo, {{ Auth::user()->name }}</p>
            <p class="mt-1 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">Kelola project Laravel, langganan, dan dokumentasi kamu dari sini.</p>

            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @php
                    $menuCards = [
                        ['route' => 'projects.index', 'icon' => 'deployed_code', 'tint' => 'bg-brand-purple/10 text-brand-purple dark:bg-brand-purple/20 dark:text-brand-purple', 'title' => 'Projects Saya', 'desc' => 'Deploy, log, .env, domain, dan file manager per project.'],
                        ['route' => 'plans.index', 'icon' => 'sell', 'title' => 'Lihat Plan', 'desc' => 'Bandingkan Starter, Standard, dan Pro — lalu checkout via Midtrans.', 'tint' => 'bg-brand-blue/10 text-light-secondary dark:bg-brand-blue/20 dark:text-brand-blue'],
                        ['route' => 'subscriptions.index', 'icon' => 'receipt_long', 'title' => 'Langganan Saya', 'desc' => 'Status langganan aktif, pending, dan masa berlakunya.', 'tint' => 'bg-brand-tosca/10 text-success dark:bg-brand-tosca/20 dark:text-brand-tosca'],
                        ['route' => 'docs', 'icon' => 'menu_book', 'title' => 'Dokumentasi', 'desc' => 'Panduan deploy key, webhook, .env, dan custom domain.', 'tint' => 'bg-brand-amber/15 text-warning dark:bg-brand-amber/20 dark:text-brand-amber'],
                    ];
                    if (Auth::user()->isAdmin()) {
                        $menuCards[] = ['route' => 'admin.monitoring', 'icon' => 'monitoring', 'title' => 'Monitoring', 'desc' => 'Status semua container, RAM/CPU server, disk, dan audit log.', 'tint' => 'bg-brand-pink/10 text-brand-pink dark:bg-brand-pink/20 dark:text-brand-pink'];
                        $menuCards[] = ['route' => 'admin.dashboard', 'icon' => 'admin_panel_settings', 'title' => 'Panel Admin', 'desc' => 'Kelola plan, approve langganan, dan pantau slot RAM.', 'tint' => 'bg-light-secondary-container dark:bg-dark-secondary-container text-light-primary dark:text-dark-primary'];
                    }
                @endphp

                @foreach ($menuCards as $card)
                    <a href="{{ route($card['route']) }}" class="group flex items-center gap-4 rounded-2xl border border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container p-5 shadow-sm transition hover:border-light-primary/50 hover:shadow">
                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl {{ $card['tint'] }}">
                            <span class="material-symbols-outlined text-[26px]" aria-hidden="true">{{ $card['icon'] }}</span>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold">{{ $card['title'] }}</span>
                            <span class="mt-0.5 block text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ $card['desc'] }}</span>
                        </span>
                        <span class="material-symbols-outlined shrink-0 text-light-outline transition group-hover:translate-x-0.5 group-hover:text-light-primary dark:text-dark-on-surface-variant dark:group-hover:text-dark-primary" aria-hidden="true">chevron_right</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
