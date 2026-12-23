<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Admin — Plan') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
                <table class="table w-full">
                    <thead>
                        <tr><th>Plan</th><th>RAM</th><th>CPU</th><th>Disk</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($plans as $plan)
                            <tr>
                                <td>{{ $plan->name }} <span class="text-xs text-gray-400">({{ $plan->slug }})</span></td>
                                <td>{{ $plan->ram_limit_mb }} MB</td>
                                <td>{{ $plan->cpu_limit }}</td>
                                <td>{{ $plan->disk_quota_mb }} MB</td>
                                <td><span class="badge {{ $plan->is_active ? 'badge-success' : 'badge-ghost' }}">{{ $plan->is_active ? 'aktif' : 'nonaktif' }}</span></td>
                                <td>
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
