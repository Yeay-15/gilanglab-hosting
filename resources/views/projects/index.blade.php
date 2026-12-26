<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-bold leading-tight text-light-on-surface dark:text-dark-on-surface">{{ __('Project Saya') }}</h2>
    </x-slot>
    <div class="py-12">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            @if (session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
            <div class="mb-4">
                <a href="{{ route('projects.create') }}" class="btn btn-primary btn-sm">Project Baru</a>
            </div>
            <div class="gl-card space-y-3 p-6">
                @forelse ($projects as $project)
                    <div class="flex items-center justify-between border-b border-light-outline-variant pb-3 last:border-0 dark:border-dark-outline-variant">
                        <div>
                            <a href="{{ route('projects.show', $project) }}" class="link link-primary font-semibold">{{ $project->name }}</a>
                            <p class="text-sm text-light-on-surface-variant dark:text-dark-on-surface-variant">{{ $project->slug }}.gilanglab.web.id · PHP {{ $project->php_version }} · {{ $project->status }}</p>
                        </div>
                        <span class="badge">{{ $project->git_branch }}</span>
                    </div>
                @empty
                    <p class="text-light-on-surface-variant dark:text-dark-on-surface-variant">Belum ada project.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
