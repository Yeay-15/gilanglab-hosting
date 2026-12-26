<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">
            {{ __('Admin Panel') }}
        </h2>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <p class="text-lg font-semibold">Halo, {{ Auth::user()->name }}</p>
            <p class="mt-1 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">Kelola plan, langganan, dan pantau server GilangLab dari sini.</p>

            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @php
                    $adminCards = [
                        ['route' => 'admin.plans.index', 'icon' => 'sell', 'tint' => 'bg-brand-purple/10 text-brand-purple dark:bg-brand-purple/20 dark:text-brand-purple', 'title' => 'Kelola Plan', 'desc' => 'Tambah, edit, hapus, dan aktifkan/nonaktifkan plan dari dashboard.'],
                        ['route' => 'admin.users.index', 'icon' => 'group', 'tint' => 'bg-brand-pink/10 text-brand-pink dark:bg-brand-pink/20 dark:text-brand-pink', 'title' => 'Kelola User', 'desc' => 'Cari user, ubah role admin/client, suspend, atau hapus akun.'],
                        ['route' => 'admin.subscriptions.index', 'icon' => 'receipt_long', 'tint' => 'bg-brand-tosca/10 text-success dark:bg-brand-tosca/20 dark:text-brand-tosca', 'title' => 'Langganan & Slot RAM', 'desc' => 'Setujui permintaan langganan, perpanjang, dan suspend akses.'],
                        ['route' => 'admin.monitoring', 'icon' => 'monitoring', 'tint' => 'bg-brand-blue/10 text-light-secondary dark:bg-brand-blue/20 dark:text-brand-blue', 'title' => 'Monitoring Server', 'desc' => 'Pantau RAM, swap, disk, container, dan audit log terbaru.'],
                        ['route' => 'dashboard', 'icon' => 'dashboard', 'tint' => 'bg-brand-amber/15 text-warning dark:bg-brand-amber/20 dark:text-brand-amber', 'title' => 'Kembali ke Dashboard', 'desc' => 'Lihat menu pengguna dan pintasan project kamu.'],
                    ];
                @endphp

                @foreach ($adminCards as $card)
                    <a href="{{ route($card['route']) }}" class="group flex items-center gap-4 rounded-2xl border border-light-outline-variant bg-light-surface-container-lowest p-5 shadow-sm transition hover:border-light-primary/50 hover:shadow dark:border-dark-outline-variant dark:bg-dark-surface-container dark:hover:border-dark-primary/60">
                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl {{ $card['tint'] }}">
                            <span class="material-symbols-outlined text-[26px]" aria-hidden="true">{{ $card['icon'] }}</span>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold text-light-on-surface dark:text-dark-on-surface">{{ $card['title'] }}</span>
                            <span class="mt-0.5 block text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ $card['desc'] }}</span>
                        </span>
                        <span class="material-symbols-outlined shrink-0 text-light-outline transition group-hover:translate-x-0.5 group-hover:text-light-primary dark:text-dark-on-surface-variant dark:group-hover:text-dark-primary" aria-hidden="true">chevron_right</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
