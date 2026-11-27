/**
 * Pemuat Leaflet bersama (Tagging Map & pemilih lokasi).
 *
 * Leaflet, markercluster, dan CSS-nya dimuat lewat dynamic import, jadi hanya diunduh di
 * halaman yang memakai peta (bukan di setiap halaman).
 */
export const DEFAULT_CENTER = [-7.4722, 112.4338]; // Mojokerto
export const DEFAULT_ZOOM = 12;
export const DETAIL_ZOOM = 17;

// Warna marker per status order (hex Tailwind: slate-500, amber-600, emerald-600).
export const STATUS = {
    belum_order: { label: 'Belum order', color: '#64748b', text: 'text-slate-500 dark:text-slate-400' },
    noo: { label: 'NOO', color: '#d97706', text: 'text-amber-700 dark:text-amber-400' },
    roo: { label: 'ROO', color: '#059669', text: 'text-emerald-700 dark:text-emerald-400' },
};
export const INACTIVE_COLOR = '#94a3b8'; // slate-400

let leafletPromise = null;
let clusterPromise = null;

export function loadLeaflet() {
    leafletPromise ??= (async () => {
        const [{ default: L }] = await Promise.all([
            import('leaflet'),
            import('leaflet/dist/leaflet.css'),
        ]);
        return L;
    })();

    return leafletPromise;
}

/** Leaflet + plugin markercluster (plugin butuh window.L sebelum dimuat). */
export function loadLeafletWithCluster() {
    clusterPromise ??= (async () => {
        const L = await loadLeaflet();
        window.L = L;
        await Promise.all([
            import('leaflet.markercluster'),
            import('leaflet.markercluster/dist/MarkerCluster.css'),
        ]);
        return L;
    })();

    return clusterPromise;
}

export function addTiles(L, map) {
    map.attributionControl.setPrefix('<a href="https://leafletjs.com" target="_blank" rel="noopener">Leaflet</a>');

    return L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors',
    }).addTo(map);
}

/**
 * Marker lingkaran solid 14px, border putih 2px (gaya di resources/css/app.css: .map-dot).
 * Bukan ikon gambar default Leaflet (sering rusak path-nya saat dibundel Vite).
 */
export function dotIcon(L, color, { inactive = false, active = false } = {}) {
    const size = active ? 20 : 14;
    const cls = ['map-dot', inactive ? 'map-dot--inactive' : '', active ? 'map-dot--active' : ''].join(' ').trim();

    return L.divIcon({
        className: 'map-dot-wrap',
        html: `<span class="${cls}" style="background-color:${color}"></span>`,
        iconSize: [size, size],
        iconAnchor: [size / 2, size / 2],
        popupAnchor: [0, -size / 2],
    });
}

/** Ikon cluster: lingkaran blue-900 solid, teks putih. */
export function clusterIcon(L, cluster) {
    const count = cluster.getChildCount();
    const size = count < 10 ? 32 : count < 100 ? 38 : 44;

    return L.divIcon({
        className: 'map-cluster-wrap',
        html: `<span class="map-cluster" style="width:${size}px;height:${size}px">${count}</span>`,
        iconSize: [size, size],
    });
}

/** Panggil invalidateSize() setiap ukuran container berubah (tab mobile, sidebar diciutkan). */
export function watchResize(map, el) {
    if (!el || typeof ResizeObserver === 'undefined') return () => {};
    const observer = new ResizeObserver(() => map.invalidateSize({ pan: false }));
    observer.observe(el);

    return () => observer.disconnect();
}

/** Angka koordinat valid dalam rentang, atau null. Menerima koma desimal. */
export function parseCoord(value, max) {
    if (value === null || value === undefined) return null;
    const text = String(value).trim().replace(',', '.');
    if (text === '' || !/^-?\d+(\.\d+)?$/.test(text)) return null;
    const num = Number(text);

    return Math.abs(num) <= max ? num : null;
}

export const fixed7 = (n) => Number(n).toFixed(7);

export function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

/** Pesan galat Geolocation API dalam bahasa Indonesia. */
export function geoErrorMessage(err) {
    if (!err) return 'Perangkat atau browser ini tidak mendukung lokasi.';
    if (err.code === 1) return 'Izin lokasi ditolak. Izinkan akses lokasi di pengaturan browser.';
    if (err.code === 3) return 'Waktu mencari lokasi habis. Coba lagi.';

    return 'Lokasi tidak bisa didapatkan. Coba lagi.';
}
