/**
 * DefectCheck geo map helpers — Leaflet + OpenStreetMap for defect pin pickers.
 * Vendored Leaflet only (no CDN). Tile domains allowed per-response via CSP.
 */
(function () {
	'use strict';

	const DEFAULT_CENTER = [51.1657, 10.4515]; // Germany centroid — neutral start
	const DEFAULT_ZOOM = 5;
	const DRAFT_ZOOM = 16;

	function t(key) {
		return typeof window.t === 'function' ? window.t('defectcheck', key) : key;
	}

	let leafletPromise = null;

	/**
	 * Lazy-load vendored Leaflet (css + js) — public forms only pull the
	 * library when a location field actually renders.
	 * @returns {Promise<boolean>} resolves true when window.L is usable
	 */
	function loadLeaflet() {
		if (leafletReady()) return Promise.resolve(true);
		if (leafletPromise) return leafletPromise;
		leafletPromise = new Promise((resolve) => {
			if (!window.OC || typeof window.OC.filePath !== 'function') { resolve(false); return; }
			const done = () => resolve(leafletReady());
			const link = document.createElement('link');
			link.rel = 'stylesheet';
			link.href = window.OC.filePath('defectcheck', 'css', 'vendor/leaflet/leaflet.css');
			document.head.appendChild(link);
			const script = document.createElement('script');
			script.src = window.OC.filePath('defectcheck', 'js', 'vendor/leaflet/leaflet.js');
			script.onload = done;
			script.onerror = () => resolve(false);
			document.head.appendChild(script);
		});
		return leafletPromise;
	}

	function leafletReady() {
		return typeof window.L !== 'undefined' && window.L && window.L.map;
	}

	function markerIconUrls() {
		const base = (window.OC && typeof window.OC.filePath === 'function')
			? window.OC.filePath('defectcheck', 'img', 'leaflet')
			: (((window.OC && typeof OC.getRootPath === 'function') ? OC.getRootPath() : '') + '/apps/defectcheck/img/leaflet');
		return {
			iconUrl: base + '/marker-icon.png',
			iconRetinaUrl: base + '/marker-icon-2x.png',
			shadowUrl: base + '/marker-shadow.png',
			iconSize: [25, 41],
			iconAnchor: [12, 41],
			popupAnchor: [1, -34],
			shadowSize: [41, 41],
		};
	}

	function ensureDefaultIcon() {
		if (!leafletReady()) return;
		try {
			window.L.Icon.Default.mergeOptions(markerIconUrls());
		} catch (_) { /* ignore */ }
	}

	/**
	 * Interactive pin picker: click/tap map to place, drag to fine-tune.
	 * Keyboard users keep lat/lng number fields (synced both ways).
	 *
	 * @param {object} opts
	 * @param {HTMLElement} opts.host — empty container for the map
	 * @param {HTMLInputElement} opts.latInput
	 * @param {HTMLInputElement} opts.lngInput
	 * @param {Array<{id?:number,label?:string,lat:number,lng:number}>} [opts.pins]
	 * @param {(pin: object) => void} [opts.onExistingClick]
	 * @returns {{ destroy: () => void, getDraft: () => {lat:number,lng:number}|null, setDraft: (lat:number,lng:number) => void, invalidate: () => void }}
	 */
	function mountPinPicker(opts) {
		const o = opts || {};
		const host = o.host;
		const latInput = o.latInput;
		const lngInput = o.lngInput;
		if (!host || !latInput || !lngInput) {
			return {
				destroy() {},
				getDraft() { return null; },
				setDraft() {},
				invalidate() {},
			};
		}

		if (!leafletReady()) {
			host.className = (host.className + ' dfc-geo-map dfc-geo-map--unavailable').trim();
			host.setAttribute('role', 'status');
			host.textContent = t('Map could not load. Enter latitude and longitude below.');
			return {
				destroy() { host.textContent = ''; },
				getDraft() {
					const lat = Number(latInput.value);
					const lng = Number(lngInput.value);
					if (!Number.isFinite(lat) || !Number.isFinite(lng)) return null;
					return { lat, lng };
				},
				setDraft(lat, lng) {
					latInput.value = String(lat);
					lngInput.value = String(lng);
				},
				invalidate() {},
			};
		}

		ensureDefaultIcon();
		host.className = (host.className + ' dfc-geo-map').trim();
		host.setAttribute('role', 'application');
		host.setAttribute('aria-label', t('Map — click to place a pin'));
		host.tabIndex = 0;

		const existing = Array.isArray(o.pins) ? o.pins.filter((p) =>
			p && Number.isFinite(Number(p.lat)) && Number.isFinite(Number(p.lng))) : [];

		let startLat = Number(latInput.value);
		let startLng = Number(lngInput.value);
		let startZoom = DRAFT_ZOOM;
		if (!Number.isFinite(startLat) || !Number.isFinite(startLng)) {
			if (existing.length === 1) {
				startLat = Number(existing[0].lat);
				startLng = Number(existing[0].lng);
			} else if (existing.length > 1) {
				startLat = existing.reduce((s, p) => s + Number(p.lat), 0) / existing.length;
				startLng = existing.reduce((s, p) => s + Number(p.lng), 0) / existing.length;
				startZoom = 12;
			} else {
				startLat = DEFAULT_CENTER[0];
				startLng = DEFAULT_CENTER[1];
				startZoom = DEFAULT_ZOOM;
			}
		}

		if (Number.isFinite(Number(o.centerLat)) && Number.isFinite(Number(o.centerLng))) {
			startLat = Number(o.centerLat);
			startLng = Number(o.centerLng);
		}
		if (Number.isFinite(Number(o.zoom))) {
			startZoom = Math.min(19, Math.max(1, Number(o.zoom)));
		}

		const map = window.L.map(host, {
			zoomControl: true,
			attributionControl: true,
		}).setView([startLat, startLng], startZoom);

		const tileUrl = typeof o.tileUrl === 'string' && /^https:\/\//.test(o.tileUrl)
			? o.tileUrl
			: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
		window.L.tileLayer(tileUrl, {
			maxZoom: 19,
			attribution: typeof o.attribution === 'string' && o.attribution !== ''
				? o.attribution
				: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a>',
		}).addTo(map);

		const existingLayer = window.L.layerGroup().addTo(map);
		existing.forEach((p) => {
			const m = window.L.marker([Number(p.lat), Number(p.lng)], {
				title: p.label || t('Pin'),
				keyboard: true,
			});
			m.bindPopup(String(p.label || t('Pin')));
			m.on('click', () => {
				if (typeof o.onExistingClick === 'function') o.onExistingClick(p);
			});
			existingLayer.addLayer(m);
		});
		if (existing.length > 1) {
			try {
				const b = existingLayer.getBounds();
				if (b && b.isValid()) map.fitBounds(b.pad(0.2));
			} catch (_) { /* ignore */ }
		}

		let draftMarker = null;
		let syncing = false;

		function writeInputs(lat, lng) {
			syncing = true;
			latInput.value = Number(lat).toFixed(7);
			lngInput.value = Number(lng).toFixed(7);
			syncing = false;
			if (typeof o.onDraft === 'function') o.onDraft(lat, lng);
		}

		function placeDraft(lat, lng, pan) {
			if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
			if (lat < -90 || lat > 90 || lng < -180 || lng > 180) return;
			writeInputs(lat, lng);
			if (draftMarker) {
				draftMarker.setLatLng([lat, lng]);
			} else {
				draftMarker = window.L.marker([lat, lng], {
					draggable: true,
					autoPan: true,
					keyboard: true,
					title: t('New pin'),
				}).addTo(map);
				draftMarker.bindTooltip(t('Drag to adjust'), { permanent: false, direction: 'top' });
				draftMarker.on('dragend', () => {
					const ll = draftMarker.getLatLng();
					writeInputs(ll.lat, ll.lng);
				});
			}
			if (pan) {
				map.panTo([lat, lng]);
			}
		}

		map.on('click', (ev) => {
			placeDraft(ev.latlng.lat, ev.latlng.lng, false);
		});

		function readInputsToDraft() {
			if (syncing) return;
			const lat = Number(latInput.value);
			const lng = Number(lngInput.value);
			if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
			placeDraft(lat, lng, true);
		}

		latInput.addEventListener('change', readInputsToDraft);
		lngInput.addEventListener('change', readInputsToDraft);

		if (Number.isFinite(Number(latInput.value)) && Number.isFinite(Number(lngInput.value))) {
			placeDraft(Number(latInput.value), Number(lngInput.value), false);
		}

		// Leaflet needs a size after dialog layout settles.
		const invalidate = () => {
			try { map.invalidateSize(true); } catch (_) { /* ignore */ }
		};
		requestAnimationFrame(() => {
			invalidate();
			setTimeout(invalidate, 50);
			setTimeout(invalidate, 200);
		});

		return {
			destroy() {
				try { map.remove(); } catch (_) { /* ignore */ }
				host.textContent = '';
			},
			getDraft() {
				if (draftMarker) {
					const ll = draftMarker.getLatLng();
					return { lat: ll.lat, lng: ll.lng };
				}
				const lat = Number(latInput.value);
				const lng = Number(lngInput.value);
				if (!Number.isFinite(lat) || !Number.isFinite(lng)) return null;
				return { lat, lng };
			},
			setDraft(lat, lng) {
				placeDraft(Number(lat), Number(lng), true);
			},
			invalidate,
		};
	}

	/**
	 * Read-only map for the admin report detail — shows an existing pin,
	 * no click/drag. Returns destroy().
	 */
	function mountPinViewer(opts) {
		const o = opts || {};
		const host = o.host;
		const lat = Number(o.lat);
		const lng = Number(o.lng);
		if (!host || !leafletReady() || !Number.isFinite(lat) || !Number.isFinite(lng)) {
			return { destroy() { if (host) host.textContent = ''; } };
		}
		ensureDefaultIcon();
		host.className = (host.className + ' dfc-geo-map dfc-geo-map--viewer').trim();
		const map = window.L.map(host, {
			zoomControl: false,
			attributionControl: true,
			dragging: false,
			scrollWheelZoom: false,
			doubleClickZoom: false,
			boxZoom: false,
			keyboard: false,
			tap: false,
			touchZoom: false,
		}).setView([lat, lng], 16);
		const tileUrl = typeof o.tileUrl === 'string' && /^https:\/\//.test(o.tileUrl)
			? o.tileUrl
			: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
		window.L.tileLayer(tileUrl, {
			maxZoom: 19,
			attribution: typeof o.attribution === 'string' && o.attribution !== ''
				? o.attribution
				: '&copy; OpenStreetMap',
		}).addTo(map);
		window.L.marker([lat, lng], { keyboard: false }).addTo(map);
		requestAnimationFrame(() => { try { map.invalidateSize(true); } catch (_) { /* ignore */ } });
		return {
			destroy() { try { map.remove(); } catch (_) { /* ignore */ } host.textContent = ''; },
		};
	}

	window.DFCGeoMap = {
		loadLeaflet,
		mountPinPicker,
		mountPinViewer,
		leafletReady,
	};
})();
