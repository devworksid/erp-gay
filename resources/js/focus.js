/**
 * Helper fokus yang aman untuk Alpine.
 *
 * - Tidak pernah error bila elemen tidak ada (null/undefined/sudah dilepas dari DOM).
 * - Menunggu sampai elemen benar-benar tampil sebelum focus(). x-show tanpa transisi baru
 *   menampilkan elemen di requestAnimationFrame berikutnya, jadi focus() di $nextTick
 *   bisa jatuh ke elemen yang masih display:none (diam-diam gagal).
 * - target boleh berupa fungsi, dievaluasi ulang tiap percobaan (cocok untuk elemen di
 *   dalam <template x-if> yang baru dirender).
 */
const MAX_FRAMES = 30; // ±0,5 detik

// Bisa difokus: masih di DOM, punya kotak (tidak display:none), dan tidak di dalam [inert]
// (mis. drawer sidebar yang inert-nya baru dilepas Alpine setelah state berubah).
const isFocusable = (el) => el.isConnected && el.getClientRects().length > 0 && !el.closest('[inert]');

const resolve = (target) => (typeof target === 'function' ? target() : target) ?? null;

export function focusSafely(target, { fallback = null, preventScroll = false } = {}) {
    let frames = 0;
    const retry = () => { if (frames++ < MAX_FRAMES) requestAnimationFrame(attempt); };

    function attempt() {
        const el = resolve(target) ?? resolve(fallback);

        if (!el || typeof el.focus !== 'function' || !isFocusable(el)) return retry();

        el.focus({ preventScroll });

        // focus() bisa gagal diam-diam; coba lagi di frame berikutnya.
        if (document.activeElement !== el) retry();
    }

    // Mulai di frame berikutnya: perubahan state Alpine (x-show, :inert) sudah diterapkan.
    requestAnimationFrame(attempt);
}

/**
 * Elemen pertama yang difokus saat dialog dibuka:
 * [data-dialog-autofocus] -> [data-dialog-cancel] -> elemen fokus pertama -> panel dialog
 * (panel memakai tabindex="-1" supaya bisa difokus).
 */
export function dialogFocusTarget(dialog) {
    if (!dialog) return null;

    return dialog.querySelector('[data-dialog-autofocus]:not([disabled])')
        ?? dialog.querySelector('[data-dialog-cancel]:not([disabled])')
        ?? dialog.querySelector('button:not([disabled]), [href], input:not([disabled]), select, textarea')
        ?? dialog;
}

export function registerFocusHelpers(Alpine) {
    // $focusSafely(el | () => el, { fallback, preventScroll })
    Alpine.magic('focusSafely', () => focusSafely);

    // $focusDialog(panel | () => panel): fokus ke isi dialog setelah tampil.
    Alpine.magic('focusDialog', () => (dialog) => focusSafely(() => dialogFocusTarget(resolve(dialog))));
}
