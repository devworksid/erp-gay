/**
 * Pengelola tema terang / gelap.
 *
 * - Pilihan pengguna disimpan di localStorage key "theme" dengan nilai "light" atau "dark"
 *   (akses dibungkus try/catch).
 * - Jika belum ada pilihan tersimpan (atau nilai lama "sistem"), tema mengikuti
 *   prefers-color-scheme perangkat dan ikut berubah saat tema perangkat berubah.
 * - Mode gelap dikontrol lewat class "dark" di <html>, plus style color-scheme supaya
 *   kontrol bawaan browser (checkbox, scrollbar, input tanggal) ikut menyesuaikan.
 * - Class awal dipasang oleh script inline di <head> (<x-theme-script />) agar tidak ada
 *   kedipan putih; file ini mengurus perubahan setelah halaman dimuat.
 */

export const THEME_KEY = 'theme';

const media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

/** Normalisasi nilai tersimpan: "light" | "dark" | null (= ikuti perangkat). */
function normalize(value) {
    if (value === 'light' || value === 'terang') return 'light';
    if (value === 'dark' || value === 'gelap') return 'dark';
    return null; // kosong, "sistem", atau nilai tidak dikenal
}

function readStored() {
    try {
        return normalize(window.localStorage.getItem(THEME_KEY));
    } catch (e) {
        return null;
    }
}

// Disimpan juga di memori, untuk berjaga-jaga jika localStorage tidak bisa diakses.
let stored = readStored();

function systemPrefersDark() {
    return !!media && media.matches;
}

export function isDark() {
    return stored ? stored === 'dark' : systemPrefersDark();
}

function apply() {
    const dark = isDark();
    const root = document.documentElement;
    root.classList.toggle('dark', dark);
    root.style.colorScheme = dark ? 'dark' : 'light';
    window.dispatchEvent(new CustomEvent('theme-changed', { detail: { dark } }));
}

export function setTheme(theme) {
    stored = normalize(theme);

    try {
        if (stored) {
            window.localStorage.setItem(THEME_KEY, stored);
        } else {
            window.localStorage.removeItem(THEME_KEY);
        }
    } catch (e) {
        // localStorage tidak tersedia (mode privat, diblokir, dll.): tema tetap berlaku untuk halaman ini.
    }

    apply();
}

export function toggleTheme() {
    setTheme(isDark() ? 'light' : 'dark');
}

function onSystemChange() {
    if (!stored) apply();
}

export function initTheme() {
    apply();

    // Selama belum ada pilihan tersimpan, ikuti perubahan tema perangkat secara langsung.
    if (media) {
        if (typeof media.addEventListener === 'function') {
            media.addEventListener('change', onSystemChange);
        } else if (typeof media.addListener === 'function') {
            media.addListener(onSystemChange); // Safari lama
        }
    }

    // Sinkronkan antar-tab.
    window.addEventListener('storage', (event) => {
        if (event.key !== THEME_KEY && event.key !== null) return;
        stored = readStored();
        apply();
    });
}

/**
 * Daftarkan komponen Alpine `themeToggle` yang dipakai oleh <x-theme-toggle />.
 */
export function registerThemeToggle(Alpine) {
    Alpine.data('themeToggle', () => ({
        dark: isDark(),

        init() {
            // Beberapa tombol bisa ada di satu halaman (dropdown & menu mobile): jaga tetap sinkron.
            window.addEventListener('theme-changed', (event) => {
                this.dark = event.detail.dark;
            });
        },

        toggle() {
            toggleTheme();
            this.dark = isDark();
        },

        get label() {
            return this.dark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap';
        },
    }));
}
