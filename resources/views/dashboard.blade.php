<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900 space-y-4">
                    <p>{{ __("You're logged in!") }}</p>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('projects.index') }}" class="btn btn-primary btn-sm">{{ __('Projects Saya') }}</a>
                        <a href="{{ route('plans.index') }}" class="btn btn-sm">{{ __('Lihat Plan') }}</a>
                        <a href="{{ route('subscriptions.index') }}" class="btn btn-sm">{{ __('Langganan Saya') }}</a>
                        @if (Auth::user()->isAdmin())
                            <a href="{{ route('admin.dashboard') }}" class="btn btn-sm btn-outline">{{ __('Panel Admin') }}</a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
