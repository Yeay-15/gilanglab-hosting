<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">{{ $project->name }}</h2>
            <a href="{{ route('projects.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-light-primary hover:underline dark:text-dark-primary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span> Project Saya
            </a>
        </div>
    </x-slot>
    <div class="py-10">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
            @if (session('error'))<div class="alert alert-error">{{ session('error') }}</div>@endif

            <div class="gl-card p-6 text-sm space-y-1">
                <p><strong>Subdomain:</strong> {{ $project->slug }}.gilanglab.web.id</p>
                <p><strong>PHP:</strong> {{ $project->php_version }} · <strong>Status:</strong> {{ $project->status }}</p>
                <p><strong>Repo:</strong> {{ $project->git_repo_url }} ({{ $project->git_branch }})</p>
                <p><strong>Container:</strong> {{ $project->container_name }} · <strong>Network:</strong> {{ $project->network_name }} ({{ $project->networkSubnet() }})</p>
                <p><strong>Database:</strong> host <code>paas_shared_db</code>, db <code>{{ $project->db_name }}</code>, user <code>{{ $project->db_user }}</code></p>
                <details>
                    <summary class="cursor-pointer text-light-on-surface-variant dark:text-dark-on-surface-variant">Password database</summary>
                    <code class="select-all">{{ $project->db_password_encrypted }}</code>
                </details>
                <p><strong>Disk terpakai:</strong> {{ $project->disk_used_mb }} MB <span class="text-light-on-surface-variant dark:text-dark-on-surface-variant">(diperbarui berkala)</span></p>
            </div>

            <div class="gl-card p-6"
                 x-data="{ stats: null, mb(b){ return b ? (b/1048576).toFixed(1) : '0' },
                           async poll(){ try { this.stats = await (await fetch('{{ route('projects.stats', $project) }}', {headers:{'Accept':'application/json'}})).json(); } catch(e){} } }"
                 x-init="poll(); setInterval(() => poll(), 3000)">
                <h3 class="font-semibold text-light-on-surface dark:text-dark-on-surface mb-2">Container</h3>
                <template x-if="stats === null"><p class="text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">Memuat status…</p></template>
                <template x-if="stats !== null">
                    <div class="flex flex-wrap items-center gap-4 text-sm">
                        <span class="badge" :class="stats.running ? 'badge-success' : 'badge-ghost'" x-text="stats.running ? 'running' : 'tidak jalan'"></span>
                        <span x-show="stats.health" x-text="'health: ' + stats.health"></span>
                        <span x-show="stats.running" x-text="'RAM: ' + mb(stats.memory_used_bytes) + ' / ' + mb(stats.memory_limit_bytes) + ' MB'"></span>
                        <span x-show="stats.running" x-text="'CPU: ' + (stats.cpu_percent ?? 0) + '%'"></span>
                    </div>
                </template>
                <div class="flex gap-2 mt-3">
                    <form method="POST" action="{{ route('projects.start', $project) }}">@csrf<button class="btn btn-sm btn-success">Start</button></form>
                    <form method="POST" action="{{ route('projects.restart', $project) }}">@csrf<button class="btn btn-sm">Restart</button></form>
                    <form method="POST" action="{{ route('projects.stop', $project) }}">@csrf<button class="btn btn-sm btn-warning">Stop</button></form>
                </div>
            </div>

            <div class="gl-card flex flex-wrap items-center justify-between gap-4 p-6">
                <div>
                    <h3 class="font-semibold text-light-on-surface dark:text-dark-on-surface">Deploy</h3>
                    <p class="text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">Clone ulang repo, build, dan restart container tenant.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('projects.filemanager', $project) }}" class="btn">File Manager</a>
                    <form method="POST" action="{{ route('projects.filemanager.stop', $project) }}">
                        @csrf
                        <button class="btn btn-ghost">Matikan File Manager</button>
                    </form>
                    <form method="POST" action="{{ route('projects.export-db', $project) }}">
                        @csrf
                        <button class="btn">Export DB</button>
                    </form>
                    <form method="POST" action="{{ route('projects.backup', $project) }}">
                        @csrf
                        <button class="btn">Backup DB</button>
                    </form>
                    <form method="POST" action="{{ route('projects.deploy', $project) }}">
                        @csrf
                        <button class="btn btn-primary">Deploy Sekarang</button>
                    </form>
                </div>
            </div>

            <div class="gl-card p-6">
                <h3 class="font-semibold text-light-on-surface dark:text-dark-on-surface mb-1">Deploy Key SSH (repo private)</h3>
                <p class="text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant mb-3">Tempel public key ini sebagai <strong>Deploy Key read-only</strong> di GitHub/GitLab repo kamu. Private key tersimpan terenkripsi dan hanya dipakai sesaat saat clone.</p>
                @if ($project->deploy_key_public)
                    <textarea readonly rows="3" class="gl-input w-full font-mono text-xs" onclick="this.select()">{{ $project->deploy_key_public }}</textarea>
                @else
                    <p class="text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant mb-3">Belum ada deploy key.</p>
                @endif
                <form method="POST" action="{{ route('projects.deploy-key', $project) }}" class="mt-3" onsubmit="return confirm('{{ $project->deploy_key_public ? 'Deploy key lama akan diganti. Public key lama tidak lagi bisa dipakai untuk clone setelah ini. Lanjutkan?' : 'Buat deploy key baru?' }}')">
                    @csrf
                    <button class="btn btn-sm">{{ $project->deploy_key_public ? 'Generate Ulang' : 'Buat Deploy Key' }}</button>
                </form>
            </div>

            <div class="gl-card p-6">
                <h3 class="font-semibold text-light-on-surface dark:text-dark-on-surface mb-3">Domain</h3>
                <div class="space-y-2 text-sm mb-4">
                    @foreach ($project->domains as $domain)
                        <div class="flex flex-wrap items-center gap-3 border-b border-light-outline-variant last:border-0 dark:border-dark-outline-variant pb-2">
                            <span class="font-medium">{{ $domain->domain }}</span>
                            <span class="badge {{ $domain->status === 'active' ? 'badge-success' : 'badge-warning' }}">{{ $domain->status }}</span>
                            <span class="text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ $domain->type }}</span>
                            @if ($domain->type === 'custom')
                                <span class="ml-auto flex gap-2">
                                    @if ($domain->status !== 'active')
                                        <form method="POST" action="{{ route('projects.domains.verify', [$project, $domain]) }}">@csrf<button class="btn btn-xs">Verifikasi DNS</button></form>
                                    @endif
                                    <form method="POST" action="{{ route('projects.domains.destroy', [$project, $domain]) }}" onsubmit="return confirm('Hapus domain ini? Route-nya akan dicabut.')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-xs btn-error">Hapus</button>
                                    </form>
                                </span>
                                @if ($domain->status !== 'active')
                                    <p class="w-full text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">
                                        Tambahkan TXT record di DNS domain kamu:
                                        <code>_gilanglab-verify.{{ $domain->domain }}</code> = <code>{{ $domain->verification_token }}</code>
                                        (lalu CNAME <code>{{ $domain->domain }}</code> ke <code>cname.gilanglab.web.id</code> — lihat panduan setelah verifikasi aktif).
                                    </p>
                                @endif
                            @endif
                        </div>
                    @endforeach
                </div>
                <form method="POST" action="{{ route('projects.domains.store', $project) }}" class="flex gap-2 items-end">
                    @csrf
                    <div class="flex-1">
                        <x-input-label for="domain" value="Custom domain baru" />
                        <x-text-input id="domain" name="domain" class="block mt-1 w-full" placeholder="tokokamu.com" required />
                    </div>
                    <button class="btn btn-primary btn-sm">Tambah Domain</button>
                </form>
            </div>

            <div class="gl-card p-6">
                <h3 class="font-semibold text-light-on-surface dark:text-dark-on-surface mb-1">Webhook GitHub (auto-deploy)</h3>
                <p class="text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant mb-3">Di GitHub repo: Settings → Webhooks → Add webhook. Payload URL di bawah, Content type <code>application/json</code>, Secret dari sini. Setiap push ke branch <code>{{ $project->git_branch }}</code> memicu deploy.</p>
                <x-input-label value="Payload URL" />
                <input readonly class="gl-input mt-1 w-full font-mono text-xs" value="{{ url('/webhooks/github/'.$project->slug) }}" onclick="this.select()" />
                <x-input-label value="Secret" class="mt-3" />
                @if ($project->webhook_secret_encrypted)
                    <textarea readonly rows="2" class="gl-input mt-1 w-full font-mono text-xs" onclick="this.select()">{{ $project->webhook_secret_encrypted }}</textarea>
                @else
                    <p class="text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant mt-1">Belum ada secret.</p>
                @endif
                <form method="POST" action="{{ route('projects.webhook-secret', $project) }}" class="mt-3" onsubmit="return confirm('Secret lama langsung tidak berlaku. GitHub webhook harus diupdate dengan secret baru. Lanjutkan?')">
                    @csrf
                    <button class="btn btn-sm">{{ $project->webhook_secret_encrypted ? 'Rotate Secret' : 'Buat Secret' }}</button>
                </form>
            </div>

            <div class="gl-card p-6">
                <h3 class="font-semibold text-light-on-surface dark:text-dark-on-surface mb-3">Pengaturan</h3>
                <form method="POST" action="{{ route('projects.update', $project) }}" class="flex flex-wrap gap-3 items-end">
                    @csrf @method('PATCH')
                    <div><x-input-label for="name" value="Nama" /><x-text-input id="name" name="name" :value="$project->name" required /></div>
                    <div><x-input-label for="git_branch" value="Branch" /><x-text-input id="git_branch" name="git_branch" :value="$project->git_branch" required /></div>
                    <x-primary-button>Simpan</x-primary-button>
                </form>
            </div>

            <div class="gl-card p-6">
                <h3 class="font-semibold text-light-on-surface dark:text-dark-on-surface mb-1">Environment (.env)</h3>
                <p class="text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant mb-3">Terenkripsi di database portal. Kunci <code>APP_URL</code> &amp; <code>DB_*</code> terkunci dan selalu diisi ulang dari nilai sistem.</p>
                <form method="POST" action="{{ route('projects.env.update', $project) }}">
                    @csrf @method('PUT')
                    <textarea name="env" rows="14" class="gl-input w-full font-mono text-xs">{{ old('env', $envText) }}</textarea>
                    <div class="mt-3"><x-primary-button>Simpan Environment</x-primary-button></div>
                </form>
            </div>

            <div class="gl-card p-6">
                <h3 class="font-semibold text-light-on-surface dark:text-dark-on-surface mb-3">Riwayat Deploy</h3>
                @forelse ($deployments as $deployment)
                    <div class="border-b border-light-outline-variant last:border-0 dark:border-dark-outline-variant py-3" x-data="{ open: false, text: '' }">
                        <div class="flex flex-wrap items-center gap-3 text-sm">
                            <span class="font-medium">{{ $deployment->created_at?->format('d M Y H:i') }}</span>
                            <span class="badge {{ $deployment->status === 'success' ? 'badge-success' : ($deployment->status === 'failed' ? 'badge-error' : 'badge-warning') }}">{{ $deployment->status }}</span>
                            <span class="text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ $deployment->triggered_by }}</span>
                            @if ($deployment->commit_sha)<code class="text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ substr($deployment->commit_sha, 0, 8) }}</code>@endif
                            @if ($deployment->status === 'success')
                                @if ($deployment->id === $project->active_release_id)
                                    <span class="badge badge-primary">aktif</span>
                                @else
                                    <form method="POST" action="{{ route('projects.rollback', [$project, $deployment]) }}" onsubmit="return confirm('Rollback ke deployment ini? Container akan dibuat ulang dari rilis tersebut.')">
                                        @csrf
                                        <button class="btn btn-xs btn-warning">Rollback</button>
                                    </form>
                                @endif
                            @endif
                            <button class="btn btn-xs ml-auto" @click="open = !open; if(open && !text){ fetch('{{ route('projects.deployments.log', [$project, $deployment]) }}').then(r => r.text()).then(t => text = t) }">Log</button>
                        </div>
                        <template x-if="open">
                            <pre class="mt-2 bg-terminal-bg text-terminal-text rounded p-3 text-xs overflow-auto max-h-80 whitespace-pre-wrap" x-text="text || 'Memuat log…'"></pre>
                        </template>
                    </div>
                @empty
                    <p class="text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">Belum ada deploy. Klik "Deploy Sekarang".</p>
                @endforelse
            </div>

            <div class="gl-card p-6" x-data="{ open: false, text: '' }">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="font-semibold text-light-on-surface dark:text-dark-on-surface">Log Aplikasi (laravel.log)</h3>
                    <button class="btn btn-xs" @click="open = !open; if(open){ fetch('{{ route('projects.app-log', $project) }}').then(r => r.ok ? r.text() : '(log belum ada)').then(t => text = t) }">Tail 200 baris</button>
                </div>
                <template x-if="open">
                    <pre class="bg-terminal-bg text-terminal-text rounded p-3 text-xs overflow-auto max-h-80 whitespace-pre-wrap" x-text="text || 'Memuat…'"></pre>
                </template>
            </div>

            <div class="gl-card p-6">
                <h3 class="mb-2 font-semibold text-light-error dark:text-dark-error">Hapus Project</h3>
                <p class="text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant mb-3">Database &amp; user tenant ikut dihapus permanen.</p>
                <form method="POST" action="{{ route('projects.destroy', $project) }}" onsubmit="return confirm('Hapus project ini permanen?')">
                    @csrf @method('DELETE')
                    <button class="btn btn-error btn-sm">Hapus Project</button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
