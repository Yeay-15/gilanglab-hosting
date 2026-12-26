<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center gap-2 rounded-xl border border-transparent bg-red-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500/40 focus:ring-offset-2 disabled:opacity-60 dark:bg-dark-error dark:text-dark-on-error dark:hover:bg-dark-error/90 dark:focus:ring-offset-dark-surface-container']) }}>
    {{ $slot }}
</button>
