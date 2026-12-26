<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Monitoring Server') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6"
             x-data="{ data: null, mb(kb){ return (kb/1024).toFixed(0) }, pct(used,total){ return total>0 ? Math.round(used/total*100) : 0 },
                       async poll(){ try { this.data = await (await fetch('{{ route('admin.monitoring.data') }}', {headers:{'Accept':'application/json'}})).json(); } catch(e){} } }"
             x-init="poll(); setInterval(() => poll(), 3000)">

            <template x-if="data === null">
                <p class="text-gray-400">Memuat data server…</p>
            </template>

            <template x-if="data !== null">
                <div class="space-y-6">
                    <div class="stats shadow w-full flex flex-wrap">
                        <div class="stat">
                            <div class="stat-title">RAM Server</div>
                            <div class="stat-value text-2xl" x-text="mb(data.server.memory_total_kb - data.server.memory_available_kb) + ' / ' + mb(data.server.memory_total_kb) + ' MB'"></div>
                            <div class="stat-desc" x-text="pct(data.server.memory_total_kb - data.server.memory_available_kb, data.server.memory_total_kb) + '% terpakai'"></div>
                        </div>
                        <div class="stat">
                            <div class="stat-title">Swap</div>
                            <div class="stat-value text-2xl" x-text="mb(data.server.swap_total_kb - data.server.swap_free_kb) + ' / ' + mb(data.server.swap_total_kb) + ' MB'"></div>
                            <div class="stat-desc" x-text="data.server.swap_total_kb ? pct(data.server.swap_total_kb - data.server.swap_free_kb, data.server.swap_total_kb) + '% terpakai' : 'tidak ada swap'"></div>
                        </div>
                        <div class="stat">
                            <div class="stat-title">Disk Root</div>
                            <div class="stat-value text-2xl" x-text="data.server.disk.used_percent + '%'"></div>
                            <div class="stat-desc" x-text="mb(data.server.disk.available_kb) + ' MB bebas dari ' + mb(data.server.disk.total_kb) + ' MB'"></div>
                        </div>
                        <div class="stat">
                            <div class="stat-title">Uptime</div>
                            <div class="stat-value text-2xl" x-text="Math.floor(data.server.uptime_seconds/86400) + ' hari ' + Math.floor(data.server.uptime_seconds%86400/3600) + ' jam'"></div>
                        </div>
                    </div>

                    <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg p-6">
                        <h3 class="font-semibold mb-3">Container</h3>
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
                                <tr x-show="data.containers.length === 0"><td colspan="4" class="text-gray-400">Tidak ada container terdaftar.</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg p-6">
                        <h3 class="font-semibold mb-3">Audit Log Terbaru</h3>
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
                                <tr x-show="data.audit_logs.length === 0"><td colspan="4" class="text-gray-400">Belum ada audit log.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </div>
    </div>
</x-app-layout>
