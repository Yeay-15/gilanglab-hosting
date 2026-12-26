@props(['value'])

<label {{ $attributes->merge(['class' => 'block text-sm font-semibold text-light-on-surface dark:text-dark-on-surface']) }}>
    {{ $value ?? $slot }}
</label>
