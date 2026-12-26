{{-- Sistem tema GilangLab: class-based dark mode + DaisyUI data-theme,
     pilihan tersimpan di localStorage (light | dark | auto), default auto (ikuti sistem).
     Diletakkan SEBELUM stylesheet agar tidak ada kedipan tema salah saat halaman dimuat. --}}
<script>
(function () {
    var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function normalize(preference) {
        return preference === 'light' || preference === 'dark' || preference === 'auto' ? preference : 'auto';
    }

    function applyTheme(preference) {
        preference = normalize(preference);
        var dark = preference === 'dark' || (preference === 'auto' && media && media.matches);
        document.documentElement.classList.toggle('dark', dark);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        window.__gilangThemePref = preference;
        return preference;
    }

    window.gilangThemeMode = function () {
        return window.__gilangThemePref || 'auto';
    };

    window.syncThemeIcons = function () {
        var dark = document.documentElement.classList.contains('dark');
        document.querySelectorAll('.theme-icon-sun').forEach(function (el) { el.hidden = !dark; });
        document.querySelectorAll('.theme-icon-moon').forEach(function (el) { el.hidden = dark; });
        document.querySelectorAll('.theme-label').forEach(function (el) { el.textContent = dark ? 'Terang' : 'Gelap'; });
    };

    window.setGilangTheme = function (preference) {
        preference = applyTheme(preference);
        try { localStorage.setItem('gilanglab-theme', preference); } catch (e) {}
        window.syncThemeIcons();
        window.dispatchEvent(new CustomEvent('gilang-theme-changed', { detail: preference }));
        return preference;
    };

    window.toggleGilangTheme = function () {
        var dark = !document.documentElement.classList.contains('dark');
        window.setGilangTheme(dark ? 'dark' : 'light');
    };

    try { applyTheme(localStorage.getItem('gilanglab-theme')); } catch (e) { applyTheme('auto'); }

    if (media && media.addEventListener) {
        media.addEventListener('change', function () {
            if (window.gilangThemeMode() === 'auto') {
                applyTheme('auto');
                window.syncThemeIcons();
                window.dispatchEvent(new CustomEvent('gilang-theme-changed', { detail: 'auto' }));
            }
        });
    }

    document.addEventListener('DOMContentLoaded', window.syncThemeIcons);
})();
</script>
