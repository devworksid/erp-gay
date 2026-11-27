/**
 * Komponen Alpine Check-In & Visit Outlet (dipakai halaman ASM, nanti juga Sales):
 * - visitStart   : pilih outlet, urut dari yang terdekat bila lokasi diizinkan.
 * - visitCheckIn : peta kecil + posisi langsung (watchPosition), status radius, foto dikompres.
 * - visitReport  : hasil kunjungan, foto tambahan (maks N, dikompres), lokasi selesai (opsional).
 * - visitMap     : peta kecil detail kunjungan (titik check-in vs titik outlet).
 *
 * Leaflet dimuat lazy lewat ./maps/leaflet.js (helper bersama Tagging Map). Objek Leaflet disimpan
 * di closure, bukan state Alpine. Aturan final tetap dicek server (VisitService).
 */
import {
    DEFAULT_CENTER, DEFAULT_ZOOM, loadLeaflet, addTiles, dotIcon, watchResize, escapeHtml, geoErrorMessage,
} from './maps/leaflet';

const OUTLET_COLOR = '#1e3a8a'; // blue-900
const USER_COLOR = '#2563eb'; // blue-600
const CHECKIN_COLOR = '#059669'; // emerald-600

export const INSECURE_NOTE = 'Lokasi dan kamera hanya bekerja di HTTPS atau localhost.';

/** Jarak dua titik (meter), haversine (sama dengan VisitService::distanceMeters). */
export function distanceMeters(lat1, lng1, lat2, lng2) {
    const rad = (d) => (d * Math.PI) / 180;
    const dLat = rad(lat2 - lat1);
    const dLng = rad(lng2 - lng1);
    const a = Math.sin(dLat / 2) ** 2 + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(dLng / 2) ** 2;

    return 2 * 6371000 * Math.asin(Math.min(1, Math.sqrt(a)));
}

/** "120 m" / "1,4 km". */
export function formatDistance(m) {
    if (m === null || m === undefined) return '';
    return m < 1000 ? `${Math.round(m).toLocaleString('id-ID')} m` : `${(m / 1000).toLocaleString('id-ID', { maximumFractionDigits: 1, minimumFractionDigits: 1 })} km`;
}

/** Pesan galat lokasi + catatan HTTPS bila halaman tidak aman. */
function locationError(err) {
    if (!window.isSecureContext) return `Lokasi tidak tersedia. ${INSECURE_NOTE}`;
    return geoErrorMessage(err);
}

/**
 * Kompres foto di browser: lebar maks & kualitas JPEG. Gagal (format tak didukung) -> file asli.
 * @returns {Promise<File>}
 */
export async function compressImage(file, maxWidth = 1280, quality = 0.8) {
    if (!file || !file.type.startsWith('image/')) return file;
    try {
        const bitmap = await loadBitmap(file);
        const scale = Math.min(1, maxWidth / bitmap.width);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close?.();
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
        if (!blob) return file;
        const name = file.name.replace(/\.[^.]+$/, '') || 'foto';

        return new File([blob], `${name}.jpg`, { type: 'image/jpeg', lastModified: Date.now() });
    } catch (e) {
        return file;
    }
}

async function loadBitmap(file) {
    if (window.createImageBitmap) {
        // imageOrientation: foto HP tegak tetap tegak.
        return createImageBitmap(file, { imageOrientation: 'from-image' });
    }
    const url = URL.createObjectURL(file);
    try {
        const img = new Image();
        img.src = url;
        await img.decode();
        return img;
    } finally {
        URL.revokeObjectURL(url);
    }
}

/** Isi <input type=file> dengan daftar File (DataTransfer). false bila browser tidak mendukung. */
function setFiles(input, files) {
    try {
        const dt = new DataTransfer();
        files.forEach((f) => dt.items.add(f));
        input.files = dt.files;
        return true;
    } catch (e) {
        return false;
    }
}

// ----------------------------------------------------------------------
// Pilih outlet
// ----------------------------------------------------------------------
const visitStart = (config) => ({
    outlets: config.outlets ?? [],
    q: '',
    position: null,
    locating: true,
    geoError: '',

    init() {
        if (!('geolocation' in navigator)) {
            this.locating = false;
            this.geoError = window.isSecureContext ? geoErrorMessage(null) : `Lokasi tidak tersedia. ${INSECURE_NOTE}`;
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (pos) => { this.position = { lat: pos.coords.latitude, lng: pos.coords.longitude }; this.locating = false; },
            (err) => { this.locating = false; this.geoError = locationError(err); },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 30000 },
        );
    },

    distanceOf(o) {
        if (!this.position || o.lat === null || o.lng === null) return null;
        return distanceMeters(this.position.lat, this.position.lng, o.lat, o.lng);
    },

    get list() {
        const term = this.q.trim().toLowerCase();
        const rows = this.outlets
            .filter((o) => !term || [o.name, o.code, o.address].some((v) => String(v ?? '').toLowerCase().includes(term)))
            .map((o) => ({ ...o, distance: this.distanceOf(o) }));

        if (this.position) {
            // Terdekat dulu; outlet tanpa titik di akhir (urut nama).
            rows.sort((a, b) => (a.distance ?? Infinity) - (b.distance ?? Infinity) || a.name.localeCompare(b.name, 'id'));
        }
        return rows;
    },

    formatDistance,
});

// ----------------------------------------------------------------------
// Check-in
// ----------------------------------------------------------------------
const visitCheckIn = (config) => {
    let L = null;
    let map = null;
    let userMarker = null;
    let accuracyCircle = null;
    let watchId = null;
    let stopResize = () => {};
    let previewUrl = null;
    let centered = false;

    return {
        outlet: config.outlet, // {lat, lng} | null
        position: null, // {lat, lng, accuracy}
        geoError: '',
        locating: true,
        photoReady: false,
        photoPreview: '',
        photoBusy: false,
        photoError: '',
        submitting: false,
        mapError: '',

        get distance() {
            if (!this.position || !this.outlet) return null;
            return distanceMeters(this.position.lat, this.position.lng, this.outlet.lat, this.outlet.lng);
        },
        get accuracyOk() { return !!this.position && this.position.accuracy <= config.maxAccuracy; },
        get inRadius() { return this.distance !== null && this.distance <= config.maxDistance; },
        get locationOk() {
            if (!this.accuracyOk) return false;
            if (!this.outlet) return config.allowNoLocation;
            return this.inRadius || config.allowOutside;
        },
        get canSubmit() { return this.locationOk && this.photoReady && !this.photoBusy && !this.submitting; },

        /** Status di atas tombol: { text, tone: emerald|red|amber|slate }. */
        get status() {
            if (this.geoError) return { text: this.geoError, tone: 'red' };
            if (!this.position) return { text: 'Mencari lokasi Anda...', tone: 'slate' };
            const acc = Math.round(this.position.accuracy);
            if (!this.accuracyOk) return { text: `Akurasi GPS rendah (±${acc} m), tunggu sebentar`, tone: 'amber' };
            if (!this.outlet) {
                return config.allowNoLocation
                    ? { text: 'Outlet belum punya titik lokasi', tone: 'amber' }
                    : { text: 'Outlet belum punya titik lokasi, check-in tidak bisa dilakukan', tone: 'red' };
            }
            const d = formatDistance(this.distance);
            if (this.inRadius) return { text: `Dalam radius (${d})`, tone: 'emerald' };
            return config.allowOutside
                ? { text: `Di luar radius (${d}), akan ditandai`, tone: 'amber' }
                : { text: `Di luar radius (${d})`, tone: 'red' };
        },
        get accuracyText() { return this.position ? `Akurasi GPS ±${Math.round(this.position.accuracy)} m` : ''; },

        async init() {
            this.startWatch();
            this.initMap();
        },

        destroy() {
            if (watchId !== null) navigator.geolocation?.clearWatch(watchId);
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            stopResize();
            map?.remove();
            map = null;
        },

        startWatch() {
            if (!('geolocation' in navigator)) {
                this.locating = false;
                this.geoError = window.isSecureContext ? geoErrorMessage(null) : `Lokasi tidak tersedia. ${INSECURE_NOTE}`;
                return;
            }
            watchId = navigator.geolocation.watchPosition(
                (pos) => {
                    this.locating = false;
                    this.geoError = '';
                    this.position = { lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: pos.coords.accuracy };
                    this.drawUser();
                },
                (err) => {
                    this.locating = false;
                    // Timeout sesaat tidak menghapus posisi terakhir; izin ditolak -> pesan jelas.
                    if (err.code === 1 || !this.position) this.geoError = locationError(err);
                },
                { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
            );
        },

        async initMap() {
            const el = this.$refs.map;
            if (!el) return;
            try {
                L = await loadLeaflet();
            } catch (e) {
                this.mapError = 'Peta gagal dimuat.';
                return;
            }
            if (!this.$refs.map) return;

            const center = this.outlet ? [this.outlet.lat, this.outlet.lng] : DEFAULT_CENTER;
            map = L.map(el, { zoomControl: true, attributionControl: true }).setView(center, this.outlet ? 17 : DEFAULT_ZOOM);
            addTiles(L, map);
            stopResize = watchResize(map, el);

            if (this.outlet) {
                L.circle(center, { radius: config.maxDistance, color: OUTLET_COLOR, weight: 1, fillColor: OUTLET_COLOR, fillOpacity: 0.08, interactive: false }).addTo(map);
                L.marker(center, { icon: dotIcon(L, OUTLET_COLOR, { active: true }), title: 'Titik outlet', keyboard: false }).addTo(map)
                    .bindTooltip('Titik outlet');
            }
            this.drawUser();
        },

        drawUser() {
            if (!map || !this.position) return;
            const latlng = [this.position.lat, this.position.lng];
            if (!userMarker) {
                accuracyCircle = L.circle(latlng, { radius: this.position.accuracy, color: USER_COLOR, weight: 1, fillOpacity: 0.1, interactive: false }).addTo(map);
                userMarker = L.circleMarker(latlng, { radius: 8, color: '#ffffff', weight: 2, fillColor: USER_COLOR, fillOpacity: 1 }).addTo(map).bindTooltip('Posisi Anda');
            } else {
                userMarker.setLatLng(latlng);
                accuracyCircle.setLatLng(latlng).setRadius(this.position.accuracy);
            }
            if (!centered) {
                centered = true;
                const points = [latlng];
                if (this.outlet) points.push([this.outlet.lat, this.outlet.lng]);
                map.fitBounds(L.latLngBounds(points).pad(0.3), { maxZoom: 18 });
            }
        },

        async pickPhoto(event) {
            const file = event.target.files?.[0];
            event.target.value = ''; // supaya memilih/memotret ulang tetap memicu change
            if (!file) return;
            this.photoBusy = true;
            this.photoError = '';
            try {
                const compressed = await compressImage(file, config.photoMaxWidth, config.photoQuality);
                if (!setFiles(this.$refs.photoInput, [compressed])) {
                    this.photoError = 'Browser ini tidak mendukung unggah foto. Perbarui browser Anda.';
                    return;
                }
                if (previewUrl) URL.revokeObjectURL(previewUrl);
                previewUrl = URL.createObjectURL(compressed);
                this.photoPreview = previewUrl;
                this.photoReady = true;
            } finally {
                this.photoBusy = false;
            }
        },

        submit(event) {
            if (!this.canSubmit) {
                event.preventDefault();
                return;
            }
            this.submitting = true;
            if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        },
    };
};

// ----------------------------------------------------------------------
// Laporan
// ----------------------------------------------------------------------
const visitReport = (config) => ({
    result: config.result ?? '',
    notes: config.notes ?? '',
    photos: [], // [{ file, url }]
    busy: false,
    photoError: '',
    lat: '',
    lng: '',
    locationNote: 'Mengambil lokasi selesai (opsional)...',
    submitting: false,

    get needsNotes() { return this.result === 'lainnya'; },
    get canSubmit() { return !!this.result && (!this.needsNotes || this.notes.trim() !== '') && !this.busy && !this.submitting; },
    get remaining() { return config.maxPhotos - this.photos.length; },

    init() {
        if (!('geolocation' in navigator) || !window.isSecureContext) {
            this.locationNote = 'Lokasi selesai tidak dicatat (tidak wajib).';
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (pos) => { this.lat = pos.coords.latitude.toFixed(7); this.lng = pos.coords.longitude.toFixed(7); this.locationNote = 'Lokasi selesai dicatat.'; },
            () => { this.locationNote = 'Lokasi selesai tidak dicatat (tidak wajib).'; },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
        );
    },

    destroy() { this.photos.forEach((p) => URL.revokeObjectURL(p.url)); },

    async addPhotos(event) {
        const files = [...(event.target.files ?? [])];
        event.target.value = '';
        if (!files.length) return;
        this.photoError = files.length > this.remaining ? `Maksimal ${config.maxPhotos} foto tambahan.` : '';
        this.busy = true;
        try {
            for (const file of files.slice(0, Math.max(0, this.remaining))) {
                const compressed = await compressImage(file, config.photoMaxWidth, config.photoQuality);
                this.photos.push({ file: compressed, url: URL.createObjectURL(compressed) });
            }
            this.sync();
        } finally {
            this.busy = false;
        }
    },

    removePhoto(index) {
        const [p] = this.photos.splice(index, 1);
        if (p) URL.revokeObjectURL(p.url);
        this.photoError = '';
        this.sync();
    },

    sync() {
        if (!setFiles(this.$refs.photosInput, this.photos.map((p) => p.file))) {
            this.photoError = 'Browser ini tidak mendukung unggah foto. Perbarui browser Anda.';
        }
    },

    submit(event) {
        if (!this.canSubmit) {
            event.preventDefault();
            return;
        }
        this.submitting = true;
    },
});

// ----------------------------------------------------------------------
// Peta detail kunjungan
// ----------------------------------------------------------------------
const visitMap = (config) => {
    let map = null;
    let stopResize = () => {};

    return {
        mapError: '',
        async init() {
            const el = this.$refs.map;
            if (!el) return;
            let L;
            try {
                L = await loadLeaflet();
            } catch (e) {
                this.mapError = 'Peta gagal dimuat.';
                return;
            }
            if (!this.$refs.map) return;

            map = L.map(el, { zoomControl: true, scrollWheelZoom: false });
            addTiles(L, map);
            stopResize = watchResize(map, el);

            const points = [];
            if (config.outlet) {
                const p = [config.outlet.lat, config.outlet.lng];
                L.circle(p, { radius: config.maxDistance, color: OUTLET_COLOR, weight: 1, fillOpacity: 0.06, interactive: false }).addTo(map);
                L.marker(p, { icon: dotIcon(L, OUTLET_COLOR, { active: true }), keyboard: false }).addTo(map).bindTooltip(`Titik outlet: ${escapeHtml(config.outletName)}`);
                points.push(p);
            }
            if (config.checkIn) {
                const p = [config.checkIn.lat, config.checkIn.lng];
                L.marker(p, { icon: dotIcon(L, CHECKIN_COLOR), keyboard: false }).addTo(map).bindTooltip('Titik check-in');
                points.push(p);
            }
            if (points.length) map.fitBounds(L.latLngBounds(points).pad(0.4), { maxZoom: 18 });
            else map.setView(DEFAULT_CENTER, DEFAULT_ZOOM);
        },
        destroy() {
            stopResize();
            map?.remove();
            map = null;
        },
    };
};

export function registerVisits(Alpine) {
    Alpine.data('visitStart', visitStart);
    Alpine.data('visitCheckIn', visitCheckIn);
    Alpine.data('visitReport', visitReport);
    Alpine.data('visitMap', visitMap);
}
