@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'text-sm font-medium text-success dark:text-emerald-300']) }}>
        {{ $status }}
    </div>
@endif
