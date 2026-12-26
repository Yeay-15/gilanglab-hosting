{{-- Sistem tema GilangLab (sesi #56): class-based dark mode + DaisyUI data-theme,
     pilihan tersimpan di localStorage, default mengikuti sistem. Diletakkan SEBELUM
     stylesheet agar tidak ada kedipan tema salah saat halaman dimuat. --}}
<script>
(function () {
    function applyTheme(preference) {
        var dark = preference === 'dark' || (preference !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', dark);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        return dark;
    }

    window.syncThemeIcons = function () {
        var dark = document.documentElement.classList.contains('dark');
        document.querySelectorAll('.theme-icon-sun').forEach(function (el) { el.hidden = !dark; });
        document.querySelectorAll('.theme-icon-moon').forEach(function (el) { el.hidden = dark; });
        document.querySelectorAll('.theme-label').forEach(function (el) { el.textContent = dark ? 'Terang' : 'Gelap'; });
    };

    window.toggleGilangTheme = function () {
        var dark = !document.documentElement.classList.contains('dark');
        document.documentElement.classList.toggle('dark', dark);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        try { localStorage.setItem('gilanglab-theme', dark ? 'dark' : 'light'); } catch (e) {}
        window.syncThemeIcons();
    };

    try { applyTheme(localStorage.getItem('gilanglab-theme')); } catch (e) { applyTheme(null); }
    document.addEventListener('DOMContentLoaded', window.syncThemeIcons);
})();
</script>
