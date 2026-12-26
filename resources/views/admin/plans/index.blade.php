<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">
                {{ __('Admin — Plan') }}
            </h2>
            <div class="flex items-center gap-3">
                <a href="{{ route('admin.plans.create') }}" class="btn btn-sm rounded-full border-light-primary bg-light-primary text-light-on-primary hover:bg-light-primary-container">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">add</span> Tambah Plan
                </a>
                <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center gap-1 text-sm font-medium text-light-primary hover:underline dark:text-dark-primary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span> Admin Panel
                </a>
            </div>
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

            <div class="gl-card overflow-x-auto p-6">
                <table class="table w-full text-sm">
                    <thead>
                        <tr>
                            <th>Plan</th>
                            <th>Harga</th>
                            <th>RAM</th>
                            <th>CPU</th>
                            <th>Disk</th>
                            <th>Langganan</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($plans as $plan)
                            <tr>
                                <td class="font-medium">
                                    {{ $plan->name }}
                                    <span class="text-xs text-light-outline dark:text-dark-on-surface-variant">({{ $plan->slug }})</span>
                                </td>
                                <td>Rp{{ number_format($plan->price_monthly_idr, 0, ',', '.') }}</td>
                                <td>{{ $plan->ram_limit_mb }} MB</td>
                                <td>{{ $plan->cpu_limit }}</td>
                                <td>{{ $plan->disk_quota_mb }} MB</td>
                                <td>{{ $plan->subscriptions_count }}</td>
                                <td><span class="badge {{ $plan->is_active ? 'badge-success' : 'badge-ghost' }}">{{ $plan->is_active ? 'aktif' : 'nonaktif' }}</span></td>
                                <td>
                                    <div class="flex flex-wrap justify-end gap-2">
                                        <a href="{{ route('admin.plans.edit', $plan) }}" class="btn btn-xs rounded-full">
                                            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">edit</span> Edit
                                        </a>
                                        <form method="POST" action="{{ route('admin.plans.toggle', $plan) }}">
                                            @csrf @method('PATCH')
                                            <button class="btn btn-xs rounded-full">{{ $plan->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.plans.destroy', $plan) }}"
                                              onsubmit="return confirm('Hapus plan {{ $plan->name }}? Tindakan ini tidak bisa dibatalkan.')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-xs btn-error rounded-full" @disabled($plan->subscriptions_count > 0)
                                                    @if ($plan->subscriptions_count > 0) title="Tidak bisa dihapus: sudah dipakai langganan" @endif>
                                                Hapus
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-light-on-surface-variant dark:text-dark-on-surface-variant">Belum ada plan. Klik "Tambah Plan".</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
