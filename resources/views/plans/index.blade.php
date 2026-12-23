<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Katalog Plan') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if (session('error'))
                <div class="alert alert-error mb-4">{{ session('error') }}</div>
            @endif

            <div class="grid gap-6 md:grid-cols-3">
                @forelse ($plans as $plan)
                    <div class="card bg-white dark:bg-gray-800 shadow-sm">
                        <div class="card-body">
                            <h3 class="card-title">{{ $plan->name }}</h3>
                            <p class="text-2xl font-bold">Rp {{ number_format($plan->price_monthly_idr, 0, ',', '.') }}<span class="text-sm font-normal">/bulan</span></p>
                            <ul class="mt-2 space-y-1 text-sm">
                                <li>RAM container: {{ $plan->ram_limit_mb }} MB</li>
                                <li>CPU: {{ $plan->cpu_limit }} vCPU</li>
                                <li>Disk: {{ $plan->disk_quota_mb }} MB</li>
                                <li>Project: {{ $plan->max_projects }}</li>
                                <li>Custom domain: {{ $plan->allow_custom_domain ? 'maks. '.$plan->max_custom_domains : 'tidak' }}</li>
                                <li>Webhook GitHub: {{ $plan->allow_webhook ? 'ya' : 'tidak' }}</li>
                            </ul>
                            <form method="POST" action="{{ route('plans.subscribe', $plan) }}" class="card-actions mt-4">
                                @csrf
                                <button type="submit" class="btn btn-primary w-full">Minta Aktivasi</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-gray-600 dark:text-gray-300">Belum ada plan aktif.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
