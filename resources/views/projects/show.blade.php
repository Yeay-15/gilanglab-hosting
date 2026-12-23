<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ $project->name }}</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
            @if (session('error'))<div class="alert alert-error">{{ session('error') }}</div>@endif

            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 text-sm space-y-1">
                <p><strong>Subdomain:</strong> {{ $project->slug }}.gilanglab.web.id</p>
                <p><strong>PHP:</strong> {{ $project->php_version }} · <strong>Status:</strong> {{ $project->status }}</p>
                <p><strong>Repo:</strong> {{ $project->git_repo_url }} ({{ $project->git_branch }})</p>
                <p><strong>Container:</strong> {{ $project->container_name }} · <strong>Network:</strong> {{ $project->network_name }} ({{ $project->networkSubnet() }})</p>
                <p><strong>Database:</strong> host <code>paas_shared_db</code>, db <code>{{ $project->db_name }}</code>, user <code>{{ $project->db_user }}</code></p>
                <details>
                    <summary class="cursor-pointer text-gray-500">Password database</summary>
                    <code class="select-all">{{ $project->db_password_encrypted }}</code>
                </details>
            </div>

            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 flex items-center justify-between">
                <div>
                    <h3 class="font-semibold">Deploy</h3>
                    <p class="text-sm text-gray-500">Clone ulang repo, build, dan restart container tenant.</p>
                </div>
                <form method="POST" action="{{ route('projects.deploy', $project) }}">
                    @csrf
                    <button class="btn btn-primary">Deploy Sekarang</button>
                </form>
            </div>

            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
                <h3 class="font-semibold mb-3">Pengaturan</h3>
                <form method="POST" action="{{ route('projects.update', $project) }}" class="flex flex-wrap gap-3 items-end">
                    @csrf @method('PATCH')
                    <div><x-input-label for="name" value="Nama" /><x-text-input id="name" name="name" :value="$project->name" required /></div>
                    <div><x-input-label for="git_branch" value="Branch" /><x-text-input id="git_branch" name="git_branch" :value="$project->git_branch" required /></div>
                    <x-primary-button>Simpan</x-primary-button>
                </form>
            </div>

            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
                <h3 class="font-semibold mb-1">Environment (.env)</h3>
                <p class="text-xs text-gray-400 mb-3">Terenkripsi di database portal. Kunci <code>APP_URL</code> &amp; <code>DB_*</code> terkunci dan selalu diisi ulang dari nilai sistem.</p>
                <form method="POST" action="{{ route('projects.env.update', $project) }}">
                    @csrf @method('PUT')
                    <textarea name="env" rows="14" class="textarea textarea-bordered w-full font-mono text-xs">{{ old('env', $envText) }}</textarea>
                    <div class="mt-3"><x-primary-button>Simpan Environment</x-primary-button></div>
                </form>
            </div>

            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
                <h3 class="font-semibold text-error mb-2">Hapus Project</h3>
                <p class="text-sm text-gray-500 mb-3">Database &amp; user tenant ikut dihapus permanen.</p>
                <form method="POST" action="{{ route('projects.destroy', $project) }}" onsubmit="return confirm('Hapus project ini permanen?')">
                    @csrf @method('DELETE')
                    <button class="btn btn-error btn-sm">Hapus Project</button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
