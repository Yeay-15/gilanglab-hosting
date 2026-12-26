{{-- Tombol ganti tema gelap/terang. Logika di inline script layout (window.toggleGilangTheme). --}}
<button type="button" onclick="toggleGilangTheme()" class="btn btn-ghost btn-sm gap-1" aria-label="Ganti tema gelap/terang" title="Ganti tema">
    <span class="material-symbols-outlined theme-icon-moon text-[20px]" aria-hidden="true">dark_mode</span>
    <span class="material-symbols-outlined theme-icon-sun text-[20px]" aria-hidden="true" hidden>light_mode</span>
    <span class="theme-label hidden xl:inline">Gelap</span>
</button>
