<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">{{ __('Project Baru') }}</h2>
            <a href="{{ route('projects.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-light-primary hover:underline dark:text-dark-primary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span> Project Saya
            </a>
        </div>
    </x-slot>
    <div class="py-10">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            @if (session('error'))<div class="alert alert-error mb-4">{{ session('error') }}</div>@endif
            <div class="gl-card p-6">
                <p class="mb-4 rounded-xl bg-light-secondary-container px-4 py-2.5 text-sm text-light-on-secondary-container dark:bg-dark-secondary-container dark:text-dark-on-secondary-container">
                    Langganan aktif: <strong>{{ $subscription->plan->name }}</strong> ({{ $subscription->plan->ram_limit_mb }} MB RAM)
                </p>
                <form method="POST" action="{{ route('projects.store') }}" class="space-y-5">
                    @csrf
                    <div>
                        <x-input-label for="name" value="Nama Project" />
                        <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name')" required />
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="slug" value="Subdomain (slug)" />
                        <div class="mt-1 flex items-center gap-2">
                            <x-text-input id="slug" name="slug" class="block w-full" :value="old('slug')" required />
                            <span class="whitespace-nowrap text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">.gilanglab.web.id</span>
                        </div>
                        <x-input-error :messages="$errors->get('slug')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="php_version" value="Versi PHP" />
                        <select id="php_version" name="php_version" class="gl-input mt-1">
                            <option value="8.3" @selected(old('php_version', '8.3') === '8.3')>8.3</option>
                            <option value="8.4" @selected(old('php_version') === '8.4')>8.4</option>
                        </select>
                    </div>
                    <div>
                        <x-input-label for="git_repo_url" value="URL Git Repository" />
                        <x-text-input id="git_repo_url" name="git_repo_url" class="mt-1 block w-full" :value="old('git_repo_url')" placeholder="https://github.com/kamu/repo.git" required />
                        <x-input-error :messages="$errors->get('git_repo_url')" class="mt-1" />
                        <p class="mt-1 text-xs text-light-on-surface-variant dark:text-dark-on-surface-variant">Hanya github.com/gitlab.com (https atau git@). Repo private memakai deploy key SSH — deploy key dibuat pada tahap deploy berikutnya.</p>
                    </div>
                    <div>
                        <x-input-label for="git_branch" value="Branch" />
                        <x-text-input id="git_branch" name="git_branch" class="mt-1 block w-full" :value="old('git_branch', 'main')" required />
                        <x-input-error :messages="$errors->get('git_branch')" class="mt-1" />
                    </div>
                    <label class="flex cursor-pointer items-center gap-2.5 text-sm text-light-on-surface dark:text-dark-on-surface">
                        <input type="checkbox" name="is_private_repo" value="1" class="gl-checkbox" @checked(old('is_private_repo')) />
                        <span>Repository private (deploy key SSH)</span>
                    </label>
                    <div class="pt-1">
                        <x-primary-button>Buat Project &amp; Database</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
