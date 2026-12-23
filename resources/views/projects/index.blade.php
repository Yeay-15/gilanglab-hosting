<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Project Saya') }}</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if (session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
            <div class="mb-4"><a href="{{ route('projects.create') }}" class="btn btn-primary btn-sm">Project Baru</a></div>
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 space-y-3">
                @forelse ($projects as $project)
                    <div class="flex items-center justify-between border-b last:border-0 pb-3">
                        <div>
                            <a href="{{ route('projects.show', $project) }}" class="font-semibold link link-primary">{{ $project->name }}</a>
                            <p class="text-sm text-gray-500">{{ $project->slug }}.gilanglab.web.id · PHP {{ $project->php_version }} · {{ $project->status }}</p>
                        </div>
                        <span class="badge">{{ $project->git_branch }}</span>
                    </div>
                @empty
                    <p class="text-gray-600 dark:text-gray-300">Belum ada project.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
