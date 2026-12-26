<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">
                {{ __('Admin — Langganan') }}
            </h2>
            <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center gap-1 text-sm font-medium text-light-primary hover:underline dark:text-dark-primary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span> Admin Panel
            </a>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="alert alert-success mb-4">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-error mb-4">{{ session('error') }}</div>
            @endif

            <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div class="gl-card p-5">
                    <div class="flex items-center gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-tosca/10 text-success dark:bg-brand-tosca/20 dark:text-brand-tosca">
                            <span class="material-symbols-outlined text-[24px]" aria-hidden="true">memory</span>
                        </span>
                        <div>
                            <p class="text-xs font-medium uppercase tracking-wide text-light-on-surface-variant dark:text-dark-on-surface-variant">Slot RAM Terpakai</p>
                            <p class="text-2xl font-extrabold text-light-on-surface dark:text-dark-on-surface">{{ $allocatedRamMb }} MB</p>
                        </div>
                    </div>
                    <p class="mt-2 text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">dari budget {{ $ramBudgetMb }} MB</p>
                </div>
            </div>

            <div class="gl-card overflow-x-auto p-6">
                <table class="table w-full text-sm">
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
                                <td>
                                    <div class="flex flex-wrap gap-2">
                                        @if ($subscription->status === 'pending')
                                            <form method="POST" action="{{ route('admin.subscriptions.approve', $subscription) }}">@csrf<button class="btn btn-sm btn-success">Aktifkan</button></form>
                                        @endif
                                        @if ($subscription->status === 'active')
                                            <form method="POST" action="{{ route('admin.subscriptions.extend', $subscription) }}">@csrf<button class="btn btn-sm">Perpanjang</button></form>
                                            <form method="POST" action="{{ route('admin.subscriptions.suspend', $subscription) }}">@csrf<button class="btn btn-sm btn-warning">Suspend</button></form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-light-on-surface-variant dark:text-dark-on-surface-variant">Belum ada permintaan langganan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
