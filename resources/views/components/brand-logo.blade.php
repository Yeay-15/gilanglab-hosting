{{-- Logo adaptif tema: versi tinta gelap untuk terang, versi terang untuk gelap. --}}
@props(['variant' => 'horizontal', 'alt' => 'GilangLab Hosting'])

@php
    $lightSrc = $variant === 'main' ? 'images/logo-main.png' : 'images/logo-horizontal.png';
    $darkSrc = $variant === 'main' ? 'images/logo-main-dark.png' : 'images/logo-horizontal-dark.png';
    $baseClass = $attributes->get('class', 'h-10 w-auto');
@endphp

<img src="{{ asset($lightSrc) }}" alt="{{ $alt }}" class="{{ $baseClass }} block dark:hidden">
<img src="{{ asset($darkSrc) }}" alt="{{ $alt }}" class="{{ $baseClass }} hidden dark:block">
