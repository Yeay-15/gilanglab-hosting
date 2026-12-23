<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Langganan Saya') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="alert alert-success mb-4">{{ session('status') }}</div>
            @endif

            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    @forelse ($subscriptions as $subscription)
                        <div class="flex items-center justify-between py-3 border-b last:border-0">
                            <div>
                                <p class="font-semibold text-gray-900 dark:text-gray-100">{{ $subscription->plan->name }}</p>
                                <p class="text-sm text-gray-500">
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
                        <p class="text-gray-600 dark:text-gray-300">Belum ada langganan. <a href="{{ route('plans.index') }}" class="link link-primary">Lihat katalog plan</a>.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
