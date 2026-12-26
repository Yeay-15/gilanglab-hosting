<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">
                {{ __('Monitoring Server') }}
            </h2>
            <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center gap-1 text-sm font-medium text-light-primary hover:underline dark:text-dark-primary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span> Admin Panel
            </a>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8"
             x-data="{ data: null, mb(kb){ return (kb/1024).toFixed(0) }, pct(used,total){ return total>0 ? Math.round(used/total*100) : 0 },
                       async poll(){ try { this.data = await (await fetch('{{ route('admin.monitoring.data') }}', {headers:{'Accept':'application/json'}})).json(); } catch(e){} } }"
             x-init="poll(); setInterval(() => poll(), 3000)">

            <template x-if="data === null">
                <p class="text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">Memuat data server…</p>
            </template>

            <template x-if="data !== null">
                <div class="space-y-6">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="gl-card p-5">
                            <div class="flex items-center gap-3">
                                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-purple/10 text-brand-purple dark:bg-brand-purple/20">
                                    <span class="material-symbols-outlined text-[24px]" aria-hidden="true">memory</span>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-xs font-medium uppercase tracking-wide text-light-on-surface-variant dark:text-dark-on-surface-variant">RAM Server</p>
                                    <p class="text-xl font-extrabold text-light-on-surface dark:text-dark-on-surface" x-text="mb(data.server.memory_total_kb - data.server.memory_available_kb) + ' / ' + mb(data.server.memory_total_kb) + ' MB'"></p>
                                </div>
                            </div>
                            <p class="mt-2 text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant" x-text="pct(data.server.memory_total_kb - data.server.memory_available_kb, data.server.memory_total_kb) + '% terpakai'"></p>
                        </div>
                        <div class="gl-card p-5">
                            <div class="flex items-center gap-3">
                                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-blue/10 text-light-secondary dark:bg-brand-blue/20 dark:text-brand-blue">
                                    <span class="material-symbols-outlined text-[24px]" aria-hidden="true">swap_horiz</span>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-xs font-medium uppercase tracking-wide text-light-on-surface-variant dark:text-dark-on-surface-variant">Swap</p>
                                    <p class="text-xl font-extrabold text-light-on-surface dark:text-dark-on-surface" x-text="mb(data.server.swap_total_kb - data.server.swap_free_kb) + ' / ' + mb(data.server.swap_total_kb) + ' MB'"></p>
                                </div>
                            </div>
                            <p class="mt-2 text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant" x-text="data.server.swap_total_kb ? pct(data.server.swap_total_kb - data.server.swap_free_kb, data.server.swap_total_kb) + '% terpakai' : 'tidak ada swap'"></p>
                        </div>
                        <div class="gl-card p-5">
                            <div class="flex items-center gap-3">
                                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-tosca/10 text-success dark:bg-brand-tosca/20 dark:text-brand-tosca">
                                    <span class="material-symbols-outlined text-[24px]" aria-hidden="true">hard_drive</span>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-xs font-medium uppercase tracking-wide text-light-on-surface-variant dark:text-dark-on-surface-variant">Disk Root</p>
                                    <p class="text-xl font-extrabold text-light-on-surface dark:text-dark-on-surface" x-text="data.server.disk.used_percent + '%'"></p>
                                </div>
                            </div>
                            <p class="mt-2 text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant" x-text="mb(data.server.disk.available_kb) + ' MB bebas dari ' + mb(data.server.disk.total_kb) + ' MB'"></p>
                        </div>
                        <div class="gl-card p-5">
                            <div class="flex items-center gap-3">
                                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-amber/15 text-warning dark:bg-brand-amber/20 dark:text-brand-amber">
                                    <span class="material-symbols-outlined text-[24px]" aria-hidden="true">schedule</span>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-xs font-medium uppercase tracking-wide text-light-on-surface-variant dark:text-dark-on-surface-variant">Uptime</p>
                                    <p class="text-xl font-extrabold text-light-on-surface dark:text-dark-on-surface" x-text="Math.floor(data.server.uptime_seconds/86400) + ' hari ' + Math.floor(data.server.uptime_seconds%86400/3600) + ' jam'"></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="gl-card overflow-x-auto p-6">
                        <h3 class="mb-3 font-semibold text-light-on-surface dark:text-dark-on-surface">Container</h3>
                        <table class="table w-full text-sm">
                            <thead><tr><th>Nama</th><th>Image</th><th>Status</th><th>RAM</th></tr></thead>
                            <tbody>
                                <template x-for="c in data.containers" :key="c.name">
                                    <tr>
                                        <td x-text="c.name"></td>
                                        <td class="text-xs" x-text="c.image"></td>
                                        <td><span class="badge" :class="c.state === 'running' ? 'badge-success' : 'badge-ghost'" x-text="c.state"></span></td>
                                        <td x-text="c.memory_used_bytes !== null ? (c.memory_used_bytes/1048576).toFixed(1) + ' MB' : '-'"></td>
                                    </tr>
                                </template>
                                <tr x-show="data.containers.length === 0"><td colspan="4" class="text-light-on-surface-variant dark:text-dark-on-surface-variant">Tidak ada container terdaftar.</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="gl-card overflow-x-auto p-6">
                        <h3 class="mb-3 font-semibold text-light-on-surface dark:text-dark-on-surface">Audit Log Terbaru</h3>
                        <table class="table w-full text-sm">
                            <thead><tr><th>Waktu</th><th>Aksi</th><th>Aktor</th><th>Project</th></tr></thead>
                            <tbody>
                                <template x-for="(log, i) in data.audit_logs" :key="i">
                                    <tr>
                                        <td x-text="log.created_at ?? '-'"></td>
                                        <td x-text="log.action"></td>
                                        <td x-text="log.actor ?? '-'"></td>
                                        <td x-text="log.project ?? '-'"></td>
                                    </tr>
                                </template>
                                <tr x-show="data.audit_logs.length === 0"><td colspan="4" class="text-light-on-surface-variant dark:text-dark-on-surface-variant">Belum ada audit log.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </div>
    </div>
</x-app-layout>
