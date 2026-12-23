<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Admin — Langganan') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="alert alert-success mb-4">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-error mb-4">{{ session('error') }}</div>
            @endif

            <div class="stats shadow mb-6 w-full">
                <div class="stat">
                    <div class="stat-title">Slot RAM Terpakai</div>
                    <div class="stat-value">{{ $allocatedRamMb }} MB</div>
                    <div class="stat-desc">dari budget {{ $ramBudgetMb }} MB</div>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
                <table class="table w-full">
                    <thead>
                        <tr><th>User</th><th>Plan</th><th>Status</th><th>Berlaku sampai</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($subscriptions as $subscription)
                            <tr>
                                <td>{{ $subscription->user->email }}</td>
                                <td>{{ $subscription->plan->name }} ({{ $subscription->plan->ram_limit_mb }} MB)</td>
                                <td><span class="badge {{ $subscription->status === 'active' ? 'badge-success' : ($subscription->status === 'pending' ? 'badge-warning' : 'badge-ghost') }}">{{ $subscription->status }}</span></td>
                                <td>{{ $subscription->expires_at?->format('d M Y') ?? '-' }}</td>
                                <td class="flex gap-2">
                                    @if ($subscription->status === 'pending')
                                        <form method="POST" action="{{ route('admin.subscriptions.approve', $subscription) }}">@csrf<button class="btn btn-sm btn-success">Aktifkan</button></form>
                                    @endif
                                    @if ($subscription->status === 'active')
                                        <form method="POST" action="{{ route('admin.subscriptions.extend', $subscription) }}">@csrf<button class="btn btn-sm">Perpanjang</button></form>
                                        <form method="POST" action="{{ route('admin.subscriptions.suspend', $subscription) }}">@csrf<button class="btn btn-sm btn-warning">Suspend</button></form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5">Belum ada permintaan langganan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
