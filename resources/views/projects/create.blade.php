<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Project Baru') }}</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            @if (session('error'))<div class="alert alert-error mb-4">{{ session('error') }}</div>@endif
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
                <p class="text-sm text-gray-500 mb-4">Langganan aktif: {{ $subscription->plan->name }} ({{ $subscription->plan->ram_limit_mb }} MB RAM)</p>
                <form method="POST" action="{{ route('projects.store') }}" class="space-y-4">
                    @csrf
                    <div>
                        <x-input-label for="name" value="Nama Project" />
                        <x-text-input id="name" name="name" class="block mt-1 w-full" :value="old('name')" required />
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="slug" value="Subdomain (slug)" />
                        <div class="flex items-center gap-2 mt-1">
                            <x-text-input id="slug" name="slug" class="block w-full" :value="old('slug')" required />
                            <span class="text-sm text-gray-400 whitespace-nowrap">.gilanglab.web.id</span>
                        </div>
                        <x-input-error :messages="$errors->get('slug')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="php_version" value="Versi PHP" />
                        <select id="php_version" name="php_version" class="select select-bordered w-full mt-1">
                            <option value="8.3" @selected(old('php_version', '8.3') === '8.3')>8.3</option>
                            <option value="8.4" @selected(old('php_version') === '8.4')>8.4</option>
                        </select>
                    </div>
                    <div>
                        <x-input-label for="git_repo_url" value="URL Git Repository" />
                        <x-text-input id="git_repo_url" name="git_repo_url" class="block mt-1 w-full" :value="old('git_repo_url')" placeholder="https://github.com/kamu/repo.git" required />
                        <x-input-error :messages="$errors->get('git_repo_url')" class="mt-1" />
                        <p class="text-xs text-gray-400 mt-1">Hanya github.com/gitlab.com (https atau git@). Repo private memakai deploy key SSH — deploy key dibuat pada tahap deploy berikutnya.</p>
                    </div>
                    <div>
                        <x-input-label for="git_branch" value="Branch" />
                        <x-text-input id="git_branch" name="git_branch" class="block mt-1 w-full" :value="old('git_branch', 'main')" required />
                        <x-input-error :messages="$errors->get('git_branch')" class="mt-1" />
                    </div>
                    <label class="label cursor-pointer justify-start gap-2">
                        <input type="checkbox" name="is_private_repo" value="1" class="checkbox" @checked(old('is_private_repo')) />
                        <span class="label-text">Repository private (deploy key SSH)</span>
                    </label>
                    <x-primary-button>Buat Project &amp; Database</x-primary-button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
