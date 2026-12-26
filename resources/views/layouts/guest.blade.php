<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-light-on-surface antialiased">
        <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-light-surface-container-low px-4">
            <div>
                <a href="/">
                    <img src="{{ asset('images/logo-horizontal.png') }}" alt="GilangLab Hosting" class="h-10 w-auto">
                </a>
            </div>

            <div class="w-full sm:max-w-md mt-6 bg-light-surface-container-lowest shadow-md overflow-hidden rounded-2xl border border-light-outline-variant">
                <div class="brand-gradient h-1.5 w-full"></div>
                <div class="px-6 py-6 sm:px-8">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </body>
</html>
