<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">
                {{ __('Admin — User') }}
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

            <form method="GET" action="{{ route('admin.users.index') }}" class="mb-4 flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ $q }}" placeholder="Cari nama atau email user…" class="gl-input max-w-sm flex-1" />
                <button class="btn btn-sm rounded-full">Cari</button>
                @if ($q !== '')
                    <a href="{{ route('admin.users.index') }}" class="btn btn-ghost btn-sm rounded-full">Reset</a>
                @endif
                <span class="ml-auto text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ $users->total() }} user</span>
            </form>

            <div class="gl-card overflow-x-auto p-6">
                <table class="table w-full text-sm">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Project</th>
                            <th>Langganan</th>
                            <th>Terdaftar</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $user)
                            <tr>
                                <td>
                                    <div class="font-medium">{{ $user->name }}</div>
                                    <div class="text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ $user->email }}</div>
                                </td>
                                <td>
                                    <span class="badge {{ $user->isAdmin() ? 'badge-primary' : 'badge-ghost' }}">{{ $user->role }}</span>
                                </td>
                                <td>
                                    <span class="badge {{ $user->status === 'suspended' ? 'badge-error' : 'badge-success' }}">{{ $user->status }}</span>
                                </td>
                                <td>{{ $user->projects_count }}</td>
                                <td>{{ $user->subscriptions_count }}</td>
                                <td class="text-xs">{{ $user->created_at?->format('d M Y') }}</td>
                                <td>
                                    @if ($user->is(Auth::user()))
                                        <span class="block text-right text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">(akun kamu)</span>
                                    @else
                                        <div class="flex flex-wrap justify-end gap-2">
                                            <form method="POST" action="{{ route('admin.users.update', $user) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="role" value="{{ $user->isAdmin() ? 'client' : 'admin' }}">
                                                <input type="hidden" name="status" value="{{ $user->status }}">
                                                <button class="btn btn-xs rounded-full">{{ $user->isAdmin() ? 'Jadikan Client' : 'Jadikan Admin' }}</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.users.update', $user) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="role" value="{{ $user->role }}">
                                                <input type="hidden" name="status" value="{{ $user->status === 'suspended' ? 'active' : 'suspended' }}">
                                                <button class="btn btn-xs rounded-full {{ $user->status === 'suspended' ? 'btn-success' : 'btn-warning' }}">
                                                    {{ $user->status === 'suspended' ? 'Aktifkan' : 'Suspend' }}
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                                  onsubmit="return confirm('Hapus user {{ $user->email }}? Tindakan ini tidak bisa dibatalkan.')">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-xs btn-error rounded-full">Hapus</button>
                                            </form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-light-on-surface-variant dark:text-dark-on-surface-variant">Tidak ada user yang cocok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($users->hasPages())
                <div class="mt-4">{{ $users->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
