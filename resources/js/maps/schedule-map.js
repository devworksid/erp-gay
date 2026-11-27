/**
 * Alpine.data('scheduleMap'): halaman Jadwal Area (ASM, read-only).
 *
 * Memakai pemuat & helper peta bersama (./leaflet.js) seperti Tagging Map. Objek Leaflet
 * disimpan di closure, BUKAN di state Alpine (proxy reaktif merusak objek Leaflet).
 *
 * config: {
 *   endpoint  : URL JSON asm/schedule/data
 *   pageUrl   : URL halaman (untuk link tanggal & sinkron filter di URL)
 *   today     : 'Y-m-d' (WIB)
 *   filters   : { sales, status }
 *   initial   : payload awal dari server (sama dengan respons endpoint)
 *   interval  : ms pembaruan otomatis (default 60000, hanya tanggal hari ini & tab aktif)
 * }
 */
import {
    DEFAULT_CENTER, DEFAULT_ZOOM, DETAIL_ZOOM,
    loadLeafletWithCluster, addTiles, dotIcon, clusterIcon, watchResize, escapeHtml,
} from './leaflet';

// Warna marker (hex Tailwind) & teks status (sama dengan DailyTaskStatus::textClass()).
export const TASK_STATUS = {
    dijadwalkan: { label: 'Dijadwalkan', color: '#64748b', text: 'text-slate-600 dark:text-slate-300' },
    berjalan: { label: 'Berjalan', color: '#2563eb', text: 'text-blue-700 dark:text-blue-400' },
    selesai: { label: 'Selesai', color: '#059669', text: 'text-emerald-700 dark:text-emerald-400' },
    terlewat: { label: 'Terlewat', color: '#dc2626', text: 'text-red-700 dark:text-red-400' },
    dibatalkan: { label: 'Dibatalkan', color: '#cbd5e1', text: 'text-slate-400 dark:text-slate-500' },
};
const ROUTE_COLOR = '#94a3b8'; // slate-400

const hasPoint = (t) => t.outlet.lat !== null && t.outlet.lng !== null;
const bySequence = (a, b) => (a.sequence ?? 1e9) - (b.sequence ?? 1e9) || a.id - b.id;

export default (config) => {
    let L = null;
    let map = null;
    let cluster = null;
    let route = null; // polyline sales terpilih
    let markers = new Map(); // task id -> { marker, status }
    let stopResize = () => {};
    let timer = null;
    let onVisibility = null;
    let fetchSeq = 0;
    let lastFetch = Date.now();
    let popupTaskId = null;
    let fitted = false;

    return {
        filters: { sales: '', status: '', ...config.filters },
        data: config.initial,
        mobileTab: 'list', // 'list' | 'map' (di bawah lg)
        ready: false,
        mapError: '',
        refreshError: '',
        loading: false,

        // ------------------------------------------------------------------
        // Data turunan
        // ------------------------------------------------------------------
        get tasks() { return this.data.tasks ?? []; },
        get stats() { return this.data.stats ?? {}; },

        /** Kelompok per area, lalu per sales; outlet urut sequence. */
        get groups() {
            const areas = new Map();
            for (const t of this.tasks) {
                if (!areas.has(t.area.id)) areas.set(t.area.id, { id: t.area.id, name: t.area.name ?? '-', sales: new Map() });
                const area = areas.get(t.area.id);
                if (!area.sales.has(t.sales.id)) area.sales.set(t.sales.id, { id: t.sales.id, name: t.sales.name ?? '-', tasks: [] });
                area.sales.get(t.sales.id).tasks.push(t);
            }

            return [...areas.values()].map((a) => ({
                ...a,
                sales: [...a.sales.values()].map((s) => {
                    const tasks = [...s.tasks].sort(bySequence);
                    const done = tasks.filter((t) => t.status === 'selesai').length;

                    return { ...s, tasks, done, total: tasks.length, percent: tasks.length ? Math.round(done / tasks.length * 100) : 0, summary: this.summary(tasks) };
                }),
            }));
        },

        get legend() {
            const counts = Object.fromEntries(Object.keys(TASK_STATUS).map((k) => [k, 0]));
            this.tasks.filter(hasPoint).forEach((t) => { if (t.status in counts) counts[t.status]++; });

            return Object.entries(TASK_STATUS).map(([key, s]) => ({ key, label: s.label, color: s.color, count: counts[key] }));
        },

        get unmappedCount() { return this.tasks.filter((t) => !hasPoint(t)).length; },

        /** "Sedang di Toko X" / "Selesai semua" / "Belum mulai" / "Berikutnya: Toko Y". */
        summary(tasks) {
            const running = tasks.find((t) => t.status === 'berjalan');
            if (running) return { text: `Sedang di ${running.outlet.name}`, cls: TASK_STATUS.berjalan.text };
            const active = tasks.filter((t) => t.status !== 'dibatalkan');
            if (active.length && active.every((t) => t.status === 'selesai')) return { text: 'Selesai semua', cls: TASK_STATUS.selesai.text };
            if (!active.some((t) => t.status === 'selesai')) {
                return active.some((t) => t.status === 'terlewat')
                    ? { text: 'Tidak dikunjungi', cls: TASK_STATUS.terlewat.text }
                    : { text: 'Belum mulai', cls: 'text-slate-500 dark:text-slate-400' };
            }
            const next = active.find((t) => t.status === 'dijadwalkan');

            return next
                ? { text: `Berikutnya: ${next.outlet.name}`, cls: 'text-slate-600 dark:text-slate-300' }
                : { text: 'Sebagian terlewat', cls: TASK_STATUS.terlewat.text };
        },

        statusClass(t) { return TASK_STATUS[t.status]?.text ?? ''; },
        times(t) {
            return [t.checked_in ? `Check-in ${t.checked_in}` : null, t.completed ? `Selesai ${t.completed}` : null].filter(Boolean).join(' · ');
        },
        number(n) { return Number(n ?? 0).toLocaleString('id-ID'); },
        hasPoint,

        /** URL halaman untuk tanggal lain, membawa filter yang sedang aktif. */
        dateUrl(date) {
            const params = new URLSearchParams();
            if (date && date !== config.today) params.set('date', date);
            if (this.filters.sales) params.set('sales', this.filters.sales);
            if (this.filters.status) params.set('status', this.filters.status);
            const qs = params.toString();

            return config.pageUrl + (qs ? `?${qs}` : '');
        },

        // ------------------------------------------------------------------
        // Siklus hidup
        // ------------------------------------------------------------------
        async init() {
            this.$watch('filters.sales', () => this.applyFilters());
            this.$watch('filters.status', () => this.applyFilters());
            // Tab mobile: container peta berubah dari tersembunyi -> tampil.
            this.$watch('mobileTab', (tab) => {
                if (tab === 'map') this.$nextTick(() => { map?.invalidateSize(); if (!fitted) this.fitAll(); });
            });

            this.startPolling();

            const el = this.$refs.map;
            if (!el) return;

            try {
                L = await loadLeafletWithCluster();
            } catch (e) {
                this.mapError = 'Peta gagal dimuat. Periksa koneksi internet lalu muat ulang halaman.';
                return;
            }
            if (!this.$refs.map) return; // komponen sudah dihapus

            map = L.map(el, { zoomControl: true }).setView(DEFAULT_CENTER, DEFAULT_ZOOM);
            addTiles(L, map);
            cluster = L.markerClusterGroup({
                showCoverageOnHover: false,
                maxClusterRadius: 40,
                iconCreateFunction: (c) => clusterIcon(L, c),
            });
            map.addLayer(cluster);
            map.on('popupclose', () => { popupTaskId = null; });
            stopResize = watchResize(map, el);
            this.ready = true;

            this.renderMarkers();
            this.fitAll();
        },

        destroy() {
            if (timer) clearInterval(timer);
            if (onVisibility) document.removeEventListener('visibilitychange', onVisibility);
            timer = null;
            onVisibility = null;
            stopResize();
            map?.remove();
            map = null;
        },

        // ------------------------------------------------------------------
        // Data & pembaruan otomatis
        // ------------------------------------------------------------------
        startPolling() {
            if (!this.data.is_today) return;
            const interval = config.interval ?? 60000;

            timer = setInterval(() => { if (!document.hidden) this.refresh(); }, interval);
            onVisibility = () => { if (!document.hidden && Date.now() - lastFetch >= interval) this.refresh(); };
            document.addEventListener('visibilitychange', onVisibility);
        },

        async refresh({ fit = false } = {}) {
            const seq = ++fetchSeq;
            lastFetch = Date.now();
            this.loading = true;
            const params = new URLSearchParams({ date: this.data.date });
            if (this.filters.sales) params.set('sales', this.filters.sales);
            if (this.filters.status) params.set('status', this.filters.status);

            try {
                const res = await fetch(`${config.endpoint}?${params}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (!res.ok) throw new Error(String(res.status));
                const json = await res.json();
                if (seq !== fetchSeq) return; // respons lama
                this.data = json;
                this.refreshError = '';
                this.renderMarkers();
                // Kartu peta bisa baru tampil (sebelumnya kosong): ukur ulang dulu.
                if (fit || !fitted) this.$nextTick(() => { map?.invalidateSize(); this.fitAll(); });
            } catch (e) {
                if (seq === fetchSeq) this.refreshError = 'Gagal memperbarui. Dicoba lagi otomatis.';
            } finally {
                if (seq === fetchSeq) this.loading = false;
            }
        },

        applyFilters() {
            const params = new URLSearchParams();
            if (this.data.date !== config.today) params.set('date', this.data.date);
            if (this.filters.sales) params.set('sales', this.filters.sales);
            if (this.filters.status) params.set('status', this.filters.status);
            const qs = params.toString();
            history.replaceState(null, '', location.pathname + (qs ? `?${qs}` : ''));
            this.refresh({ fit: true });
        },

        // ------------------------------------------------------------------
        // Peta
        // ------------------------------------------------------------------
        iconFor(t) {
            return dotIcon(L, TASK_STATUS[t.status]?.color ?? ROUTE_COLOR, { inactive: t.status === 'dibatalkan' });
        },

        /** Sinkronkan marker dengan data: marker lama diperbarui warnanya, bukan dibuat ulang. */
        renderMarkers() {
            if (!map || !cluster) return;
            const wanted = new Map(this.tasks.filter(hasPoint).map((t) => [t.id, t]));

            for (const [id, entry] of markers) {
                if (!wanted.has(id)) {
                    cluster.removeLayer(entry.marker);
                    markers.delete(id);
                }
            }

            const added = [];
            for (const t of wanted.values()) {
                const entry = markers.get(t.id);
                if (entry) {
                    if (entry.status !== t.status) {
                        entry.marker.setIcon(this.iconFor(t));
                        entry.status = t.status;
                    }
                    continue;
                }
                const marker = L.marker([t.outlet.lat, t.outlet.lng], { icon: this.iconFor(t), title: t.outlet.name, keyboard: true, riseOnHover: true });
                marker.on('click', () => this.openPopup(t.id));
                markers.set(t.id, { marker, status: t.status });
                added.push(marker);
            }
            if (added.length) cluster.addLayers(added);

            this.renderRoute();

            // Popup yang sedang terbuka ikut diperbarui (status/jam), atau ditutup bila task hilang.
            if (popupTaskId !== null) {
                const t = wanted.get(popupTaskId);
                if (t) map.eachLayer((layer) => { if (layer instanceof L.Popup) layer.setContent(this.popupHtml(t)); });
                else map.closePopup();
            }
        },

        /** Garis urutan kunjungan, hanya untuk sales yang dipilih di filter. */
        renderRoute() {
            if (route) { route.remove(); route = null; }
            if (!this.filters.sales) return;

            const points = this.tasks
                .filter((t) => String(t.sales.id) === String(this.filters.sales) && hasPoint(t) && t.status !== 'dibatalkan')
                .sort(bySequence)
                .map((t) => [t.outlet.lat, t.outlet.lng]);
            if (points.length < 2) return;

            route = L.polyline(points, { color: ROUTE_COLOR, weight: 2, opacity: 0.9, interactive: false }).addTo(map);
        },

        fitAll() {
            if (!map) return;
            const points = this.tasks.filter(hasPoint).map((t) => [t.outlet.lat, t.outlet.lng]);
            // Peta tersembunyi (tab Daftar di mobile): tunda sampai tampil.
            if (!map.getSize().x) return;
            fitted = true;
            if (points.length) {
                map.fitBounds(L.latLngBounds(points), { padding: [40, 40], maxZoom: DETAIL_ZOOM - 1 });
            } else {
                map.setView(DEFAULT_CENTER, DEFAULT_ZOOM);
            }
        },

        popupHtml(t) {
            const status = TASK_STATUS[t.status];
            const gmaps = `https://www.google.com/maps?q=${encodeURIComponent(`${t.outlet.lat},${t.outlet.lng}`)}`;
            const times = this.times(t);

            // <div>, bukan <p>: CSS Leaflet memberi margin besar pada <p> di dalam popup.
            return `
                <div class="min-w-[200px] max-w-[260px] text-sm">
                    <div class="font-semibold text-slate-900 dark:text-slate-100">${escapeHtml(t.outlet.name)}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">${escapeHtml([t.outlet.code, t.area.name].filter(Boolean).join(' · '))}</div>
                    <div class="mt-2 text-xs text-slate-700 dark:text-slate-300">${escapeHtml(t.sales.name)} · Urutan ${escapeHtml(t.sequence ?? '-')}</div>
                    <div class="mt-1 text-xs font-bold ${status?.text ?? ''}">${escapeHtml(t.status_label)}</div>
                    ${times ? `<div class="mt-1 text-xs tabular-nums text-slate-600 dark:text-slate-400">${escapeHtml(times)}</div>` : ''}
                    ${this.visitHtml(t)}
                    ${t.outlet.address ? `<div class="mt-1 text-xs text-slate-500 dark:text-slate-400">${escapeHtml(t.outlet.address)}</div>` : ''}
                    <div class="mt-2 flex flex-wrap gap-x-3 text-xs">
                        <a href="${gmaps}" target="_blank" rel="noopener" class="font-semibold text-blue-700 hover:underline dark:text-blue-400">Google Maps</a>
                        ${t.visit ? `<a href="${escapeHtml(t.visit.url)}" class="font-semibold text-blue-700 hover:underline dark:text-blue-400">Lihat kunjungan</a>` : ''}
                    </div>
                </div>`;
        },

        /** Baris hasil kunjungan tertaut di popup (kosong bila belum ada kunjungan). */
        visitHtml(t) {
            if (!t.visit) return '';
            const v = t.visit;
            const parts = [
                v.result_label ? `<span class="font-bold ${v.result_class ?? ''}">${escapeHtml(v.result_label)}</span>` : '<span class="font-bold text-blue-700 dark:text-blue-400">Kunjungan berjalan</span>',
                `<span class="tabular-nums">${escapeHtml(this.visitTimes(v))}</span>`,
                v.distance ? `<span class="tabular-nums">${escapeHtml(v.distance)}</span>` : '',
                v.outside_radius ? '<span class="font-medium text-amber-700 dark:text-amber-400">Di luar radius</span>' : '',
                v.no_location ? '<span class="font-medium text-amber-700 dark:text-amber-400">Tanpa titik lokasi</span>' : '',
            ].filter(Boolean);

            return `<div class="mt-1 text-xs text-slate-600 dark:text-slate-400">Kunjungan: ${parts.join(' · ')}</div>`;
        },

        /** "08.10–08.35" atau "sejak 08.10" (kunjungan berjalan). */
        visitTimes(v) {
            return v.check_out ? `${v.check_in}–${v.check_out}` : `sejak ${v.check_in}`;
        },

        openPopup(id) {
            const t = this.tasks.find((x) => x.id === id);
            const entry = markers.get(id);
            if (!map || !t || !entry) return;

            cluster.zoomToShowLayer(entry.marker, () => {
                popupTaskId = id;
                L.popup({ maxWidth: 280, autoPanPadding: [24, 24] })
                    .setLatLng(entry.marker.getLatLng())
                    .setContent(this.popupHtml(t))
                    .openOn(map);
                popupTaskId = id; // popupclose dari popup lama bisa mengosongkannya
            });
        },

        /** Klik outlet di daftar: pindah ke peta (mobile), zoom ke marker, buka popup. */
        focusTask(id) {
            if (this.mobileTab !== 'map') {
                this.mobileTab = 'map';
                this.$nextTick(() => { map?.invalidateSize(); this.openPopup(id); });
            } else {
                this.openPopup(id);
            }
        },
    };
};
