@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full ps-3 pe-4 py-2 border-l-4 border-light-primary text-start text-base font-medium text-light-primary bg-light-secondary-container focus:outline-none dark:border-dark-primary dark:text-dark-primary dark:bg-dark-secondary-container transition duration-150 ease-in-out'
            : 'block w-full ps-3 pe-4 py-2 border-l-4 border-transparent text-start text-base font-medium text-light-on-surface-variant hover:text-light-on-surface hover:bg-light-surface-container-low hover:border-light-outline-variant focus:outline-none dark:text-dark-on-surface-variant dark:hover:text-dark-on-surface dark:hover:bg-dark-surface-container-high dark:hover:border-dark-outline-variant transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
