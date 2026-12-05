/**
 * DefectCheck geo map helpers — Leaflet + OpenStreetMap for defect pin pickers.
 * Vendored Leaflet only (no CDN). Tile domains allowed per-response via CSP.
 */
(function () {
	'use strict';

	const DEFAULT_CENTER = [51.1657, 10.4515]; // Germany centroid — neutral start
	const DEFAULT_ZOOM = 5;
	const DRAFT_ZOOM = 16;
	const DEFAULT_TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
	const DEFAULT_TILE_ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a>';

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
			script.onerror = () => { leafletPromise = null; resolve(false); };
			document.head.appendChild(script);
		});
		return leafletPromise;
	}

	function leafletReady() {
		return typeof window.L !== 'undefined' && window.L && window.L.map;
	}

	function decorateAttributionLinks(host) {
		if (!host || typeof host.querySelectorAll !== 'function') return;
		const hint = t('(opens in a new tab)');
		const decorate = () => {
			host.querySelectorAll('.leaflet-control-attribution a[target="_blank"]').forEach((link) => {
				const existing = typeof link.querySelector === 'function' ? link.querySelector('.dfc-sr-only') : null;
				if ((existing && String(existing.textContent || '').indexOf(hint) !== -1)
					|| String(link.textContent || '').indexOf(hint) !== -1) return;
				const span = document.createElement('span');
				span.className = 'dfc-sr-only';
				span.textContent = ' ' + hint;
				link.appendChild(span);
			});
		};
		decorate();
		requestAnimationFrame(decorate);
	}

	function addTileLayer(map, candidateUrl, candidateAttribution) {
		const tileUrl = typeof candidateUrl === 'string' && /^https:\/\//.test(candidateUrl)
			? candidateUrl
			: DEFAULT_TILE_URL;
		window.L.tileLayer(tileUrl, {
			maxZoom: 19,
			// Nextcloud pages send Referrer-Policy: no-referrer. OSM requires
			// an origin referrer on tile requests; this image-level policy is
			// deliberately least-privilege (origin only, never the form URL).
			referrerPolicy: 'strict-origin-when-cross-origin',
			attribution: typeof candidateAttribution === 'string' && candidateAttribution !== ''
				? candidateAttribution
				: DEFAULT_TILE_ATTRIBUTION,
		}).addTo(map);
	}

	/**
	 * Parse a coordinate from a DOM input value or descriptor config.
	 * Empty/whitespace strings and null/undefined mean "unset" — never 0:
	 * Number('') === 0 would fabricate a Null-Island draft and satisfy a
	 * required location field without any user action (phantom pin).
	 * @param {*} value
	 * @returns {number|null} finite number, or null when unset/invalid
	 */
	function parseCoordinate(value) {
		if (value === null || value === undefined) return null;
		if (typeof value === 'string' && value.trim() === '') return null;
		const n = Number(value);
		return Number.isFinite(n) ? n : null;
	}

	function markerIconBase() {
		return (window.OC && typeof window.OC.filePath === 'function')
			? window.OC.filePath('defectcheck', 'img', 'leaflet')
			: (((window.OC && typeof OC.getRootPath === 'function') ? OC.getRootPath() : '') + '/apps/defectcheck/img/leaflet');
	}

	function ensureDefaultIcon() {
		if (!leafletReady()) return;
		try {
			// Leaflet resolves default icons as imagePath + 'marker-icon.png'
			// — passing absolute icon*Url options gets prefixed by the
			// detected imagePath anyway and 404s. Set the directory instead.
			window.L.Icon.Default.mergeOptions({
				imagePath: markerIconBase() + '/',
				iconSize: [25, 41],
				iconAnchor: [12, 41],
				popupAnchor: [1, -34],
				shadowSize: [41, 41],
			});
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
					const lat = parseCoordinate(latInput.value);
					const lng = parseCoordinate(lngInput.value);
					if (lat === null || lng === null) return null;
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
			p && parseCoordinate(p.lat) !== null && parseCoordinate(p.lng) !== null) : [];

		let startLat = parseCoordinate(latInput.value);
		let startLng = parseCoordinate(lngInput.value);
		let startZoom = DRAFT_ZOOM;
		if (startLat === null || startLng === null) {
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

		const cfgLat = parseCoordinate(o.centerLat);
		const cfgLng = parseCoordinate(o.centerLng);
		if (cfgLat !== null && cfgLng !== null) {
			startLat = cfgLat;
			startLng = cfgLng;
		}
		const zoomInput = o.zoomInput || null;
		const configuredZoom = parseCoordinate(o.zoom);
		const inputZoom = zoomInput ? parseCoordinate(zoomInput.value) : null;
		const cfgZoom = configuredZoom !== null ? configuredZoom : inputZoom;
		if (cfgZoom !== null) {
			startZoom = Math.min(19, Math.max(1, cfgZoom));
		}

		const map = window.L.map(host, {
			zoomControl: true,
			attributionControl: true,
		}).setView([startLat, startLng], startZoom);

		addTileLayer(map, o.tileUrl, o.attribution);
		decorateAttributionLinks(host);

		const existingLayer = window.L.layerGroup().addTo(map);
		existing.forEach((p) => {
			const m = window.L.marker([Number(p.lat), Number(p.lng)], {
				title: p.label || t('Pin'),
				keyboard: true,
			});
			// bindPopup(string) treats the label as HTML — a stored label
			// would be stored XSS. A textContent node is always inert.
			const popupLabel = document.createElement('span');
			popupLabel.textContent = String(p.label || t('Pin'));
			m.bindPopup(popupLabel);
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
			const lat = parseCoordinate(latInput.value);
			const lng = parseCoordinate(lngInput.value);
			if (lat === null || lng === null) return;
			placeDraft(lat, lng, true);
		}

		latInput.addEventListener('change', readInputsToDraft);
		lngInput.addEventListener('change', readInputsToDraft);

		function readZoomInputToMap() {
			if (!zoomInput) return;
			const z = parseCoordinate(zoomInput.value);
			if (z === null) return;
			map.setZoom(Math.min(19, Math.max(1, z)));
		}
		if (zoomInput && typeof zoomInput.addEventListener === 'function') {
			zoomInput.addEventListener('change', readZoomInputToMap);
			map.on('zoomend', () => {
				zoomInput.value = String(map.getZoom());
			});
		}

		const seedLat = parseCoordinate(latInput.value);
		const seedLng = parseCoordinate(lngInput.value);
		if (seedLat !== null && seedLng !== null) {
			placeDraft(seedLat, seedLng, false);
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
				latInput.removeEventListener('change', readInputsToDraft);
				lngInput.removeEventListener('change', readInputsToDraft);
				if (zoomInput && typeof zoomInput.removeEventListener === 'function') {
					zoomInput.removeEventListener('change', readZoomInputToMap);
				}
				try { map.remove(); } catch (_) { /* ignore */ }
				host.textContent = '';
			},
			getDraft() {
				if (draftMarker) {
					const ll = draftMarker.getLatLng();
					return { lat: ll.lat, lng: ll.lng };
				}
				const lat = parseCoordinate(latInput.value);
				const lng = parseCoordinate(lngInput.value);
				if (lat === null || lng === null) return null;
				return { lat, lng };
			},
			setDraft(lat, lng) {
				const plat = parseCoordinate(lat);
				const plng = parseCoordinate(lng);
				if (plat === null || plng === null) return;
				placeDraft(plat, plng, true);
			},
			invalidate,
		};
	}

	/**
	 * Deterministic categorical pin hue — fixed 8-hue rotation hashed by
	 * the category wire value (spec MH-05c). Returns the HUE only; the
	 * lightness/saturation live in geo-map.css so dark/high-contrast
	 * themes retune one place and legend dots can never disagree with
	 * map pins (same function, same --dfc-pin-hue custom property).
	 *
	 * @param {string|null} key category wire value
	 * @returns {number} 0–359
	 */
	var PIN_HUES = [210, 25, 150, 265, 45, 190, 330, 95];
	function pinHue(key) {
		var k = String(key === null || key === undefined ? '' : key);
		var h = 0;
		for (var i = 0; i < k.length; i++) {
			h = ((h << 5) - h + k.charCodeAt(i)) | 0;
		}
		return PIN_HUES[Math.abs(h) % PIN_HUES.length];
	}

	function categoryDivIcon(key) {
		return window.L.divIcon({
			className: 'dfc-pin',
			html: '<span class="dfc-pin__dot" style="--dfc-pin-hue:' + pinHue(key) + '" aria-hidden="true"></span>',
			iconSize: [26, 30],
			iconAnchor: [13, 30],
			popupAnchor: [0, -28],
		});
	}

	/**
	 * Read-only overview map — one pin per located report, fit-bounds.
	 * Popups are DOM nodes built by the caller (NN-05: never innerHTML
	 * with stored data — the popup builder uses textContent).
	 *
	 * @param {object} opts
	 * @param {HTMLElement} opts.host
	 * @param {string} [opts.tileUrl]
	 * @param {string} [opts.attribution]
	 * @param {number} [opts.centerLat]
	 * @param {number} [opts.centerLng]
	 * @param {number} [opts.zoom]
	 * @param {(pin: object) => Node} [opts.popupFor] — returns popup DOM
	 * @param {string} [opts.unavailableText]
	 * @returns {{ destroy: () => void, setPins: (pins: object[]) => void, invalidate: () => void, openPinFor: (id: number) => void }}
	 */
	function mountOverview(opts) {
		const o = opts || {};
		const host = o.host;
		if (!host || !leafletReady()) {
			if (host) {
				host.className = (host.className + ' dfc-geo-map--unavailable').trim();
				host.setAttribute('role', 'status');
				host.textContent = o.unavailableText || t('Map could not load.');
			}
			return { destroy() { if (host) host.textContent = ''; }, setPins() {}, invalidate() {}, openPinFor() {} };
		}
		ensureDefaultIcon();
		host.className = (host.className + ' dfc-geo-map').trim();

		const reducedMotion = typeof window.matchMedia === 'function'
			&& window.matchMedia('(prefers-reduced-motion: reduce)').matches;

		const ovLat = parseCoordinate(o.centerLat);
		const ovLng = parseCoordinate(o.centerLng);
		const ovZoom = parseCoordinate(o.zoom);
		let startLat = ovLat !== null ? ovLat : DEFAULT_CENTER[0];
		let startLng = ovLng !== null ? ovLng : DEFAULT_CENTER[1];
		let startZoom = ovZoom !== null ? Math.min(19, Math.max(1, ovZoom)) : DEFAULT_ZOOM;

		const map = window.L.map(host, {
			zoomControl: true,
			attributionControl: true,
		}).setView([startLat, startLng], startZoom);

		addTileLayer(map, o.tileUrl, o.attribution);
		decorateAttributionLinks(host);

		const layer = window.L.layerGroup().addTo(map);
		const markers = {};
		let fitted = false;

		function setPins(pins) {
			layer.clearLayers();
			Object.keys(markers).forEach(function (k) { delete markers[k]; });
			const valid = (Array.isArray(pins) ? pins : []).filter(function (p) {
				return p && parseCoordinate(p.lat) !== null && parseCoordinate(p.lng) !== null;
			});
			valid.forEach(function (p) {
				const m = window.L.marker([Number(p.lat), Number(p.lng)], {
					icon: categoryDivIcon(p.category),
					keyboard: true,
					title: typeof p.referenceCode === 'string' ? p.referenceCode : t('Report'),
				});
				if (typeof o.popupFor === 'function') {
					const node = o.popupFor(p);
					if (node instanceof Node) { m.bindPopup(node); }
				}
				m.__dfcReportId = Number(p.id);
				markers[Number(p.id)] = m;
				layer.addLayer(m);
			});
			if (valid.length > 0 && !fitted) {
				fitted = true;
				try {
					const b = layer.getBounds();
					if (b && b.isValid()) {
						if (reducedMotion) { map.fitBounds(b.pad(0.15), { animate: false }); }
						else { map.fitBounds(b.pad(0.15)); }
					}
				} catch (_) { /* ignore */ }
			}
		}

		function openPinFor(id) {
			const m = markers[Number(id)];
			if (!m) { return; }
			try {
				if (reducedMotion) { map.setView(m.getLatLng(), Math.max(map.getZoom(), 13), { animate: false }); }
				else { map.setView(m.getLatLng(), Math.max(map.getZoom(), 13)); }
				m.openPopup();
			} catch (_) { /* ignore */ }
		}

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
			setPins,
			invalidate,
			openPinFor,
		};
	}

	/**
	 * Read-only map for the admin report detail — shows an existing pin,
	 * no click/drag. Returns destroy().
	 */
	function mountPinViewer(opts) {
		const o = opts || {};
		const host = o.host;
		const lat = parseCoordinate(o.lat);
		const lng = parseCoordinate(o.lng);
		if (!host || !leafletReady() || lat === null || lng === null) {
			return { destroy() { if (host) host.textContent = ''; } };
		}
		ensureDefaultIcon();
		host.className = (host.className + ' dfc-geo-map dfc-geo-map--viewer').trim();
		if (typeof o.ariaLabel === 'string' && o.ariaLabel !== '') {
			host.setAttribute('role', 'region');
			host.setAttribute('aria-label', o.ariaLabel);
		}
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
		}).setView([lat, lng], parseCoordinate(o.zoom) !== null ? Math.min(19, Math.max(1, parseCoordinate(o.zoom))) : 16);
		addTileLayer(map, o.tileUrl, o.attribution);
		decorateAttributionLinks(host);
		window.L.marker([lat, lng], { keyboard: false }).addTo(map);
		const invalidate = () => {
			try { map.invalidateSize(true); } catch (_) { /* ignore */ }
		};
		requestAnimationFrame(() => { invalidate(); setTimeout(invalidate, 50); });
		return {
			destroy() { try { map.remove(); } catch (_) { /* ignore */ } host.textContent = ''; },
			invalidate,
		};
	}

	window.DFCGeoMap = {
		loadLeaflet,
		mountPinPicker,
		mountPinViewer,
		mountOverview,
		pinHue,
		leafletReady,
	};
})();
