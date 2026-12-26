<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">
            {{ __('Katalog Plan') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            @if (session('error'))
                <div class="alert alert-error mb-4">{{ session('error') }}</div>
            @endif

            <div class="grid gap-6 md:grid-cols-3">
                @forelse ($plans as $plan)
                    <div class="card relative overflow-hidden border {{ $plan->slug === 'standard' ? 'border-light-primary ring-2 ring-light-primary/30 dark:border-dark-primary dark:ring-dark-primary/30' : 'border-light-outline-variant dark:border-dark-outline-variant' }} bg-light-surface-container-lowest shadow-sm dark:bg-dark-surface-container">
                        @if ($plan->slug === 'standard')
                            <div class="brand-gradient h-1.5 w-full"></div>
                            <span class="badge badge-success absolute right-4 top-4">Direkomendasikan</span>
                        @endif
                        <div class="card-body">
                            <h3 class="card-title">{{ $plan->name }}</h3>
                            <p class="text-2xl font-bold">Rp {{ number_format($plan->price_monthly_idr, 0, ',', '.') }}<span class="text-sm font-normal text-light-on-surface-variant dark:text-dark-on-surface-variant">/bulan</span></p>
                            <ul class="mt-2 space-y-1 text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">
                                <li>RAM container: <strong class="text-light-on-surface dark:text-dark-on-surface">{{ $plan->ram_limit_mb }} MB</strong></li>
                                <li>CPU: <strong class="text-light-on-surface dark:text-dark-on-surface">{{ $plan->cpu_limit }} vCPU</strong></li>
                                <li>Disk: <strong class="text-light-on-surface dark:text-dark-on-surface">{{ rtrim(rtrim(number_format($plan->disk_quota_mb / 1024, 1, '.', ''), '0'), '.') }} GB</strong></li>
                                <li>Project: <strong class="text-light-on-surface dark:text-dark-on-surface">{{ $plan->max_projects }}</strong></li>
                                <li>Custom domain: <strong class="text-light-on-surface dark:text-dark-on-surface">{{ $plan->allow_custom_domain ? 'maks. '.$plan->max_custom_domains : 'tidak' }}</strong></li>
                                <li>Webhook GitHub: <strong class="text-light-on-surface dark:text-dark-on-surface">{{ $plan->allow_webhook ? 'ya' : 'tidak' }}</strong></li>
                            </ul>
                            <div class="card-actions mt-4">
                                <a href="{{ route('plans.checkout', $plan) }}" class="btn w-full {{ $plan->slug === 'standard' ? 'border-light-primary bg-light-primary text-light-on-primary hover:bg-light-primary-container' : 'btn-outline' }}">Pilih {{ $plan->name }}</a>
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-light-on-surface-variant dark:text-dark-on-surface-variant">Belum ada plan aktif.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
