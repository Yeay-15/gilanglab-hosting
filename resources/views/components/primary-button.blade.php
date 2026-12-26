<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center gap-2 rounded-xl border border-transparent bg-light-primary px-4 py-2.5 text-sm font-semibold text-light-on-primary shadow-sm transition hover:bg-light-primary-container focus:outline-none focus:ring-2 focus:ring-light-primary/40 focus:ring-offset-2 disabled:opacity-60 dark:bg-dark-primary dark:text-dark-on-primary dark:hover:bg-dark-primary-container dark:focus:ring-offset-dark-surface-container']) }}>
    {{ $slot }}
</button>
