/**
 * Angka badge menu panel (sidebar & bottom nav), mis. Approval menunggu & Pesan belum dibaca.
 *
 * Pemakaian (layouts/panel.blade.php, membungkus seluruh isi <body>):
 *   x-data="menuCounts({ approvals: 3, messages: 1 }, '/master/messages/unread-count')"
 *
 * - counts : angka awal dari server (kunci yang tidak dikirim dianggap 0 oleh view).
 * - pollUrl: URL JSON {count} untuk kunci `pollKey` (default 'messages'). Kosong/null ->
 *   polling TIDAK dijalankan sama sekali (tanpa interval, tanpa listener, tanpa error).
 * - Polling hanya saat tab aktif; interval & listener dibersihkan saat komponen dihapus.
 * - Semua state dibaca lewat `this` (bukan variabel global).
 */
export function registerMenuCounts(Alpine) {
    Alpine.data('menuCounts', (counts = {}, pollUrl = null, pollKey = 'messages', interval = 60000) => ({
        counts: { ...counts },
        pollUrl: pollUrl || null,
        pollKey,
        timer: null,
        onVisibility: null,
        busy: false,

        init() {
            if (!this.pollUrl) return;

            this.timer = setInterval(() => this.poll(), interval);
            this.onVisibility = () => this.poll();
            document.addEventListener('visibilitychange', this.onVisibility);
        },

        destroy() {
            if (this.timer) clearInterval(this.timer);
            if (this.onVisibility) document.removeEventListener('visibilitychange', this.onVisibility);
            this.timer = null;
            this.onVisibility = null;
        },

        /** "99+" bila lebih dari 99. */
        short(n) {
            return n > 99 ? '99+' : String(n ?? 0);
        },

        poll() {
            if (!this.pollUrl || this.busy || document.visibilityState !== 'visible') return;
            this.busy = true;

            fetch(this.pollUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then((r) => (r.ok ? r.json() : null))
                .then((d) => {
                    if (d && Number.isInteger(d.count)) this.counts[this.pollKey] = d.count;
                })
                .catch(() => {})
                .finally(() => {
                    this.busy = false;
                });
        },
    }));
}
