<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">
            {{ __('Langganan Saya') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="alert alert-success mb-4">{{ session('status') }}</div>
            @endif

            <div class="gl-card overflow-hidden">
                <div class="p-6">
                    @forelse ($subscriptions as $subscription)
                        <div class="flex items-center justify-between border-b border-light-outline-variant py-3 last:border-0 dark:border-dark-outline-variant">
                            <div>
                                <p class="font-semibold text-light-on-surface dark:text-dark-on-surface">{{ $subscription->plan->name }}</p>
                                <p class="text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">
                                    @if ($subscription->expires_at)
                                        Berlaku sampai {{ $subscription->expires_at->format('d M Y') }}
                                    @else
                                        Menunggu aktivasi admin
                                    @endif
                                </p>
                            </div>
                            <span class="badge {{ $subscription->status === 'active' ? 'badge-success' : ($subscription->status === 'pending' ? 'badge-warning' : 'badge-ghost') }}">{{ $subscription->status }}</span>
                        </div>
                    @empty
                        <p class="text-light-on-surface-variant dark:text-dark-on-surface-variant">Belum ada langganan. <a href="{{ route('plans.index') }}" class="link link-primary">Lihat katalog plan</a>.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
