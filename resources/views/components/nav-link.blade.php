@props(['active'])

@php
$classes = ($active ?? false)
            ? 'inline-flex items-center px-1 pt-1 border-b-2 border-light-primary text-sm font-medium leading-5 text-light-primary focus:outline-none dark:border-dark-primary dark:text-dark-primary transition duration-150 ease-in-out'
            : 'inline-flex items-center px-1 pt-1 border-b-2 border-transparent text-sm font-medium leading-5 text-light-on-surface-variant hover:border-light-outline-variant hover:text-light-on-surface focus:outline-none dark:text-dark-on-surface-variant dark:hover:border-dark-outline-variant dark:hover:text-dark-on-surface transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
