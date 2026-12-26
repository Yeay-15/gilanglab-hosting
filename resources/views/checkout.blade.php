<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-light-on-surface dark:text-dark-on-surface leading-tight">
            {{ __('Konfirmasi Pesanan') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <a href="{{ route('plans.index') }}" class="inline-flex items-center gap-1 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant hover:text-light-primary">
                <span class="material-symbols-outlined text-[20px]" aria-hidden="true">arrow_back</span> Kembali ke Paket
            </a>

            <div class="mt-4 overflow-hidden rounded-2xl border border-light-outline-variant dark:border-dark-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container shadow-md">
                <div class="brand-gradient h-1.5 w-full"></div>
                <div class="p-6 sm:p-8">
                    <div class="flex flex-col justify-between gap-4 border-b border-light-outline-variant dark:border-dark-outline-variant pb-5 sm:flex-row sm:items-center">
                        <div>
                            <span class="rounded-full bg-light-secondary-container dark:bg-dark-secondary-container px-2.5 py-0.5 text-xs font-medium text-light-on-secondary-container dark:text-dark-on-secondary-container">Paket Dipilih</span>
                            <h3 class="mt-2 text-xl font-bold">{{ $plan->name }} — Laravel Mini-PaaS</h3>
                            <p class="mt-1 font-mono text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">
                                {{ $plan->ram_limit_mb }} MB RAM · {{ $plan->cpu_limit }} vCPU · {{ rtrim(rtrim(number_format($plan->disk_quota_mb / 1024, 1, '.', ''), '0'), '.') }} GB Disk
                                @if ($plan->allow_custom_domain) · +{{ $plan->max_custom_domains }} Custom Domain @endif
                                · Backup {{ $plan->slug === 'starter' ? 'Mingguan' : 'Harian' }}
                            </p>
                        </div>
                        <div class="sm:text-right">
                            <p class="text-2xl font-extrabold">Rp{{ number_format((int) $plan->price_monthly_idr, 0, ',', '.') }}</p>
                            <p class="text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">per 30 hari</p>
                        </div>
                    </div>

                    <ul class="mt-5 space-y-2 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">
                        <li class="flex gap-2"><span class="material-symbols-outlined text-[18px] text-light-primary dark:text-dark-primary">check_circle</span> 1 project Laravel (PHP 8.3 / 8.4) + database MariaDB terisolasi</li>
                        <li class="flex gap-2"><span class="material-symbols-outlined text-[18px] text-light-primary dark:text-dark-primary">check_circle</span> Subdomain HTTPS gratis <span class="font-mono">{nama}.gilanglab.web.id</span></li>
                        <li class="flex gap-2"><span class="material-symbols-outlined text-[18px] text-light-primary dark:text-dark-primary">check_circle</span> Auto-deploy webhook, rollback 1-klik, backup terjadwal</li>
                        <li class="flex gap-2"><span class="material-symbols-outlined text-[18px] text-light-primary dark:text-dark-primary">check_circle</span> Pembayaran aman via Midtrans (VA bank, e-wallet, QRIS, kartu) — aktivasi otomatis setelah pembayaran terkonfirmasi</li>
                    </ul>

                    @if (session('error'))
                        <div class="alert alert-error mt-5">{{ session('error') }}</div>
                    @endif

                    <form method="POST" action="{{ route('plans.subscribe', $plan) }}" class="mt-6">
                        @csrf
                        <button type="submit" class="btn w-full border-light-primary bg-light-primary text-light-on-primary hover:bg-light-primary-container">
                            <span class="material-symbols-outlined text-[20px]" aria-hidden="true">lock</span>
                            Lanjutkan ke Pembayaran
                        </button>
                    </form>
                    <p class="mt-3 text-center text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">Kamu akan diarahkan ke halaman pembayaran Midtrans yang aman. Langganan aktif otomatis setelah pembayaran terkonfirmasi.</p>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
