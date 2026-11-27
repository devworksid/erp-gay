/**
 * Alpine.data('locationPicker'): pemilih titik lokasi di form outlet (<x-location-picker>).
 *
 * - Klik peta menaruh/memindahkan marker (bisa digeser); input latitude/longitude ikut terisi.
 * - Mengetik koordinat memindahkan marker. "Gunakan lokasi saya" & "Hapus titik".
 * - Objek Leaflet disimpan di closure (bukan state Alpine).
 *
 * config: { lat, lng }  (string/angka/null)
 */
import {
    DEFAULT_CENTER, DEFAULT_ZOOM, DETAIL_ZOOM,
    loadLeaflet, addTiles, dotIcon, watchResize, parseCoord, fixed7, geoErrorMessage,
} from './leaflet';

export default (config = {}) => {
    let L = null;
    let map = null;
    let marker = null;
    let stopResize = () => {};

    const clean = (v) => (v === null || v === undefined ? '' : String(v));

    return {
        lat: clean(config.lat),
        lng: clean(config.lng),
        locating: false,
        geoError: '',
        mapError: '',

        get point() {
            const lat = parseCoord(this.lat, 90);
            const lng = parseCoord(this.lng, 180);

            return lat === null || lng === null ? null : [lat, lng];
        },
        get hasPoint() { return this.point !== null; },

        async init() {
            // Mengetik koordinat -> marker ikut pindah.
            this.$watch('lat', () => this.syncMarker(true));
            this.$watch('lng', () => this.syncMarker(true));

            try {
                L = await loadLeaflet();
            } catch (e) {
                this.mapError = 'Peta gagal dimuat. Koordinat tetap bisa diisi manual.';
                return;
            }

            const el = this.$refs.map;
            if (!el) return;

            map = L.map(el, { scrollWheelZoom: false }).setView(this.point ?? DEFAULT_CENTER, this.point ? DETAIL_ZOOM : DEFAULT_ZOOM);
            addTiles(L, map);
            // Zoom roda mouse hanya setelah peta diklik (supaya scroll halaman tidak tersangkut).
            map.on('focus', () => map.scrollWheelZoom.enable());
            map.on('blur', () => map.scrollWheelZoom.disable());
            map.on('click', (e) => this.setFromLatLng(e.latlng));
            stopResize = watchResize(map, el);

            this.syncMarker(false);
        },

        destroy() {
            stopResize();
            map?.remove();
            map = null;
        },

        setFromLatLng(latlng) {
            const p = latlng.wrap();
            this.lat = fixed7(p.lat);
            this.lng = fixed7(p.lng);
            this.geoError = '';
        },

        /** Samakan marker dengan isi input (tanpa menulis ulang input). */
        syncMarker(pan) {
            if (!map) return;
            const point = this.point;

            if (!point) {
                marker?.remove();
                marker = null;
                return;
            }

            if (!marker) {
                marker = L.marker(point, { draggable: true, icon: dotIcon(L, '#1d4ed8', { active: true }), keyboard: false });
                marker.on('dragend', () => this.setFromLatLng(marker.getLatLng()));
                marker.addTo(map);
            } else {
                marker.setLatLng(point);
            }

            if (pan && !map.getBounds().pad(-0.1).contains(point)) {
                map.setView(point, Math.max(map.getZoom(), 15));
            }
        },

        useMyLocation() {
            this.geoError = '';
            if (!('geolocation' in navigator)) {
                this.geoError = geoErrorMessage(null);
                return;
            }
            this.locating = true;
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.locating = false;
                    this.lat = fixed7(pos.coords.latitude);
                    this.lng = fixed7(pos.coords.longitude);
                    map?.setView([pos.coords.latitude, pos.coords.longitude], DETAIL_ZOOM);
                },
                (err) => {
                    this.locating = false;
                    this.geoError = geoErrorMessage(err) + ' Atau pilih titik di peta.';
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
            );
        },

        clearPoint() {
            this.lat = '';
            this.lng = '';
            this.geoError = '';
        },
    };
};
