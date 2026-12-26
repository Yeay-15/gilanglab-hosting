<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">
                {{ $plan->exists ? 'Edit Plan: '.$plan->name : 'Tambah Plan Baru' }}
            </h2>
            <a href="{{ route('admin.plans.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-light-primary hover:underline dark:text-dark-primary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span> Kembali ke Daftar Plan
            </a>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            @if ($errors->any())
                <div class="alert alert-error mb-4">
                    <ul class="list-disc pl-5 text-sm">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store') }}" class="gl-card space-y-5 p-6">
                @csrf
                @if ($plan->exists)
                    @method('PUT')
                @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <x-input-label for="name" value="Nama Plan" />
                        <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $plan->name)" placeholder="Contoh: Standard" required />
                    </div>
                    <div>
                        <x-input-label for="slug" value="Slug" />
                        <x-text-input id="slug" name="slug" class="mt-1 block w-full" :value="old('slug', $plan->slug)" placeholder="standard" required />
                        <p class="mt-1 text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">Huruf kecil, angka, dan tanda strip. Unik per plan.</p>
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-3">
                    <div>
                        <x-input-label for="price_monthly_idr" value="Harga / bulan (Rp)" />
                        <x-text-input id="price_monthly_idr" name="price_monthly_idr" type="number" min="0" step="1" class="mt-1 block w-full" :value="old('price_monthly_idr', $plan->price_monthly_idr ?? 0)" required />
                    </div>
                    <div>
                        <x-input-label for="ram_limit_mb" value="RAM (MB)" />
                        <x-text-input id="ram_limit_mb" name="ram_limit_mb" type="number" min="64" step="1" class="mt-1 block w-full" :value="old('ram_limit_mb', $plan->ram_limit_mb)" required />
                    </div>
                    <div>
                        <x-input-label for="cpu_limit" value="CPU (vCPU)" />
                        <x-text-input id="cpu_limit" name="cpu_limit" type="number" min="0.1" step="0.05" class="mt-1 block w-full" :value="old('cpu_limit', $plan->cpu_limit)" required />
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-3">
                    <div>
                        <x-input-label for="disk_quota_mb" value="Disk (MB)" />
                        <x-text-input id="disk_quota_mb" name="disk_quota_mb" type="number" min="128" step="1" class="mt-1 block w-full" :value="old('disk_quota_mb', $plan->disk_quota_mb)" required />
                    </div>
                    <div>
                        <x-input-label for="max_projects" value="Maks. Project" />
                        <x-text-input id="max_projects" name="max_projects" type="number" min="1" max="255" step="1" class="mt-1 block w-full" :value="old('max_projects', $plan->max_projects ?? 1)" required />
                    </div>
                    <div>
                        <x-input-label for="max_custom_domains" value="Maks. Custom Domain" />
                        <x-text-input id="max_custom_domains" name="max_custom_domains" type="number" min="0" max="255" step="1" class="mt-1 block w-full" :value="old('max_custom_domains', $plan->max_custom_domains ?? 0)" />
                        <p class="mt-1 text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">Dipakai jika custom domain diizinkan.</p>
                    </div>
                </div>

                <div class="space-y-3 rounded-xl border border-light-outline-variant p-4 dark:border-dark-outline-variant">
                    <label class="flex cursor-pointer items-center gap-2.5 text-sm text-light-on-surface dark:text-dark-on-surface">
                        <input type="hidden" name="allow_custom_domain" value="0">
                        <input type="checkbox" name="allow_custom_domain" value="1" class="gl-checkbox" @checked(old('allow_custom_domain', $plan->allow_custom_domain))>
                        <span>Izinkan custom domain</span>
                    </label>
                    <label class="flex cursor-pointer items-center gap-2.5 text-sm text-light-on-surface dark:text-dark-on-surface">
                        <input type="hidden" name="allow_webhook" value="0">
                        <input type="checkbox" name="allow_webhook" value="1" class="gl-checkbox" @checked(old('allow_webhook', $plan->allow_webhook))>
                        <span>Izinkan webhook GitHub (auto-deploy)</span>
                    </label>
                    <label class="flex cursor-pointer items-center gap-2.5 text-sm text-light-on-surface dark:text-dark-on-surface">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" class="gl-checkbox" @checked(old('is_active', $plan->is_active))>
                        <span>Tampilkan plan di katalog (aktif)</span>
                    </label>
                </div>

                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <button type="submit" class="btn rounded-full border-light-primary bg-light-primary text-light-on-primary hover:bg-light-primary-container">
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">save</span> {{ $plan->exists ? 'Simpan Perubahan' : 'Simpan Plan' }}
                    </button>
                    <a href="{{ route('admin.plans.index') }}" class="btn btn-ghost rounded-full">Batal</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
