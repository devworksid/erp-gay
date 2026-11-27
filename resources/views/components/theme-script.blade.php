{{--
    Pasang class "dark" + color-scheme di <html> SEBELUM CSS dimuat, supaya tidak ada
    kedipan putih saat halaman dibuka dalam mode gelap. Logika lengkap ada di resources/js/theme.js.
    Letakkan komponen ini di <head>, sebelum @vite.

    Nilai localStorage "theme": "light" | "dark". Kosong / "sistem" / tidak dikenal = ikuti perangkat.
--}}
<meta name="color-scheme" content="light dark">
<script>
    (function () {
        var theme = null;
        try {
            theme = window.localStorage.getItem('theme');
        } catch (e) {}
        if (theme === 'terang') theme = 'light';
        if (theme === 'gelap') theme = 'dark';
        var dark = theme === 'dark'
            || (theme !== 'light' && !!window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
        var root = document.documentElement;
        if (dark) {
            root.classList.add('dark');
        } else {
            root.classList.remove('dark');
        }
        root.style.colorScheme = dark ? 'dark' : 'light';
    })();
</script>
