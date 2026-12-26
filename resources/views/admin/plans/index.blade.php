<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">
                {{ __('Admin — Plan') }}
            </h2>
            <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center gap-1 text-sm font-medium text-light-primary hover:underline dark:text-dark-primary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span> Admin Panel
            </a>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="gl-card overflow-x-auto p-6">
                <table class="table w-full text-sm">
                    <thead>
                        <tr><th>Plan</th><th>RAM</th><th>CPU</th><th>Disk</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($plans as $plan)
                            <tr>
                                <td class="font-medium">{{ $plan->name }} <span class="text-xs text-light-outline dark:text-dark-on-surface-variant">({{ $plan->slug }})</span></td>
                                <td>{{ $plan->ram_limit_mb }} MB</td>
                                <td>{{ $plan->cpu_limit }}</td>
                                <td>{{ $plan->disk_quota_mb }} MB</td>
                                <td><span class="badge {{ $plan->is_active ? 'badge-success' : 'badge-ghost' }}">{{ $plan->is_active ? 'aktif' : 'nonaktif' }}</span></td>
                                <td class="text-right">
                                    <form method="POST" action="{{ route('admin.plans.toggle', $plan) }}">
                                        @csrf @method('PATCH')
                                        <button class="btn btn-sm">{{ $plan->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
