// @ts-check
/**
 * GEO-MAP PHANTOM-PIN CONTRACT — regression for
 * dfc-vis-r4-phantom-pin-required-location (phantom_default_satisfies_required_field).
 *
 * Number('') === 0 made an empty lat/lng pair read as a valid coordinate:
 * a first-paint mount placed a fabricated 0,0 draft, fired onDraft, and let a
 * required "Where is it?" field submit Null-Island answers with zero user
 * action. These legs execute the real js/common/geo-map.js (IIFE) against a
 * minimal DOM/Leaflet stub — empty/unset inputs must never seed a draft, a
 * marker, or a draft readout, while real pins and coordinates still work.
 */
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { beforeAll, describe, expect, it, vi } from 'vitest';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const src = readFileSync(join(root, 'js/common/geo-map.js'), 'utf8');

/* ── Minimal DOM + Leaflet harness (vitest env is `node`) ──────────────── */

function fakeEl(tag) {
	return {
		tagName: String(tag || 'div').toUpperCase(),
		className: '',
		textContent: '',
		value: '',
		tabIndex: 0,
		children: [],
		attrs: {},
		listeners: {},
		setAttribute(k, v) { this.attrs[k] = v; },
		getAttribute(k) { return this.attrs[k]; },
		appendChild(c) { this.children.push(c); return c; },
		addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); },
		removeEventListener(type, fn) { this.listeners[type] = (this.listeners[type] || []).filter((f) => f !== fn); },
		dispatch(type, ev) { (this.listeners[type] || []).forEach((f) => f(ev || { type })); },
	};
}

function makeLeaflet(state) {
	const map = {
		handlers: {},
		setView(latlng, zoom) { state.views.push({ latlng, zoom }); return this; },
		on(type, fn) { this.handlers[type] = fn; },
		panTo() {},
		setZoom(z) { state.zooms.push(z); },
		invalidateSize() {},
		remove() {},
		fitBounds() {},
		getZoom() { return 10; },
	};
	return {
		map(host) { state.maps.push({ host, handlers: map.handlers }); return map; },
		tileLayer(url, options) { state.tileLayers.push({ url, options }); return { addTo() { return this; } }; },
		layerGroup() {
			return {
				addTo() { return this; },
				addLayer() {},
				clearLayers() {},
				getBounds() { return null; },
			};
		},
		marker(latlng, options) {
			const m = {
				latlng,
				options: options || {},
				getLatLng() { return this.latlng; },
				setLatLng(ll) { this.latlng = ll; },
				addTo() { return this; },
				bindTooltip() {},
				bindPopup() {},
				on() {},
			};
			state.markerCalls.push(m);
			return m;
		},
		divIcon() { return {}; },
		Icon: { Default: { mergeOptions() {} } },
	};
}

function freshState() {
	return { maps: [], views: [], markerCalls: [], zooms: [], tileLayers: [] };
}

let DFCGeoMap;

beforeAll(async () => {
	globalThis.window = {
		t: (app, key) => key,
		OC: { filePath: (app, type, file) => `/apps/${app}/${type}/${file}` },
	};
	globalThis.document = {
		createElement: (tag) => fakeEl(tag),
		head: fakeEl('head'),
	};
	globalThis.requestAnimationFrame = (fn) => { fn(); return 0; };
	await import('../../js/common/geo-map.js');
	DFCGeoMap = globalThis.window.DFCGeoMap;
});

function mount(state, opts = {}) {
	globalThis.window.L = makeLeaflet(state);
	const host = fakeEl('div');
	const latInput = fakeEl('input');
	const lngInput = fakeEl('input');
	const onDraft = vi.fn();
	const picker = DFCGeoMap.mountPinPicker({
		host, latInput, lngInput, onDraft, ...opts,
	});
	return { host, latInput, lngInput, onDraft, picker };
}

const draftMarkers = (state) => state.markerCalls.filter((m) => m.options.draggable === true);

/* ── Behavioural legs ──────────────────────────────────────────────────── */

describe('phantom-pin regression (required location field)', () => {
	it('first-paint mount on EMPTY inputs places no draft, fires no onDraft', () => {
		const state = freshState();
		const { latInput, lngInput, onDraft, picker } = mount(state);
		expect(draftMarkers(state)).toHaveLength(0);
		expect(latInput.value).toBe('');
		expect(lngInput.value).toBe('');
		expect(onDraft).not.toHaveBeenCalled();
		expect(picker.getDraft()).toBeNull();
	});

	it('whitespace-only inputs are unset too', () => {
		const state = freshState();
		const latInput = fakeEl('input');
		const lngInput = fakeEl('input');
		latInput.value = '   ';
		lngInput.value = ' ';
		const onDraft = vi.fn();
		globalThis.window.L = makeLeaflet(state);
		const picker = DFCGeoMap.mountPinPicker({
			host: fakeEl('div'), latInput, lngInput, onDraft,
		});
		expect(draftMarkers(state)).toHaveLength(0);
		expect(onDraft).not.toHaveBeenCalled();
		expect(picker.getDraft()).toBeNull();
	});

	it('a single filled axis can never fabricate the other axis as 0', () => {
		const state = freshState();
		const { latInput, lngInput, onDraft, picker } = mount(state);
		latInput.value = '52.3935';
		lngInput.value = '';
		latInput.dispatch('change');
		latInput.value = '';
		lngInput.value = '13.0566';
		lngInput.dispatch('change');
		expect(draftMarkers(state)).toHaveLength(0);
		expect(onDraft).not.toHaveBeenCalled();
		expect(picker.getDraft()).toBeNull();
	});

	it('both axes filled via change still place a real draft', () => {
		const state = freshState();
		const { latInput, lngInput, onDraft } = mount(state);
		latInput.value = '52.3935';
		lngInput.value = '13.0566';
		latInput.dispatch('change');
		expect(draftMarkers(state)).toHaveLength(1);
		expect(onDraft).toHaveBeenCalledWith(52.3935, 13.0566);
		expect(latInput.value).toBe('52.3935000');
		expect(lngInput.value).toBe('13.0566000');
	});

	it('map click still places a real draft at the clicked coordinate', () => {
		const state = freshState();
		const { onDraft } = mount(state);
		state.maps[0].handlers.click({ latlng: { lat: 52.4, lng: 13.1 } });
		expect(draftMarkers(state)).toHaveLength(1);
		expect(onDraft).toHaveBeenCalledWith(52.4, 13.1);
	});

	it('mount-restore with real pre-filled coordinates still seeds the draft', () => {
		const state = freshState();
		const latInput = fakeEl('input');
		const lngInput = fakeEl('input');
		latInput.value = '52.3935000';
		lngInput.value = '13.0566000';
		const onDraft = vi.fn();
		globalThis.window.L = makeLeaflet(state);
		DFCGeoMap.mountPinPicker({
			host: fakeEl('div'), latInput, lngInput, onDraft,
		});
		expect(draftMarkers(state)).toHaveLength(1);
		expect(onDraft).toHaveBeenCalledWith(52.3935, 13.0566);
	});

	it('setDraft ignores empty strings but accepts real coordinates', () => {
		const state = freshState();
		const { picker, onDraft } = mount(state);
		picker.setDraft('', '');
		expect(draftMarkers(state)).toHaveLength(0);
		expect(onDraft).not.toHaveBeenCalled();
		picker.setDraft(52.4, 13.1);
		expect(draftMarkers(state)).toHaveLength(1);
		expect(onDraft).toHaveBeenCalledWith(52.4, 13.1);
	});

	it('empty descriptor center is unset — falls back to DEFAULT_CENTER', () => {
		const state = freshState();
		mount(state, { centerLat: '', centerLng: '', zoom: '' });
		expect(state.views).toHaveLength(1);
		expect(state.views[0].latlng).toEqual([51.1657, 10.4515]);
		expect(state.views[0].zoom).toBe(5);
	});

	it('getDraft on the Leaflet-unavailable fallback returns null for empty inputs', () => {
		globalThis.window.L = undefined;
		const host = fakeEl('div');
		const latInput = fakeEl('input');
		const lngInput = fakeEl('input');
		const picker = DFCGeoMap.mountPinPicker({ host, latInput, lngInput });
		expect(host.className).toContain('dfc-geo-map--unavailable');
		expect(picker.getDraft()).toBeNull();
		latInput.value = '52.3935';
		lngInput.value = '13.0566';
		expect(picker.getDraft()).toEqual({ lat: 52.3935, lng: 13.0566 });
	});


	it('zoom input and map zoom stay bidirectionally synchronized', () => {
		const state = freshState();
		const zoomInput = fakeEl('input');
		zoomInput.value = '7';
		mount(state, { zoomInput });
		expect(state.views[0].zoom).toBe(7);
		zoomInput.value = '12';
		zoomInput.dispatch('change');
		expect(state.zooms).toContain(12);
		state.maps[0].handlers.zoomend();
		expect(zoomInput.value).toBe('10');
	});

	it('tile layers use the canonical OSM host and explicit least-privilege referrer policy', () => {
		const state = freshState();
		mount(state);
		expect(state.tileLayers).toHaveLength(1);
		expect(state.tileLayers[0].url).toBe('https://tile.openstreetmap.org/{z}/{x}/{y}.png');
		expect(state.tileLayers[0].options.referrerPolicy).toBe('strict-origin-when-cross-origin');
	});

	it('rendered target-blank attribution links carry a localized sr-only new-tab hint', () => {
		const state = freshState();
		const host = fakeEl('div');
		const link = fakeEl('a');
		link.textContent = 'OpenStreetMap';
		link.querySelector = (selector) => selector === '.dfc-sr-only'
			? (link.children.find((child) => child.className === 'dfc-sr-only') || null)
			: null;
		host.querySelectorAll = (selector) => selector === '.leaflet-control-attribution a[target="_blank"]' ? [link] : [];
		globalThis.window.L = makeLeaflet(state);
		DFCGeoMap.mountPinPicker({ host, latInput: fakeEl('input'), lngInput: fakeEl('input') });
		const hints = link.children.filter((child) => child.className === 'dfc-sr-only');
		expect(hints).toHaveLength(1);
		expect(hints[0].textContent).toBe(' (opens in a new tab)');
	});

	it('mountPinViewer refuses empty-string coordinates instead of rendering Null Island', () => {
		const state = freshState();
		globalThis.window.L = makeLeaflet(state);
		DFCGeoMap.mountPinViewer({ host: fakeEl('div'), lat: '', lng: '' });
		expect(state.maps).toHaveLength(0);
		DFCGeoMap.mountPinViewer({ host: fakeEl('div'), lat: '52.3935', lng: '13.0566' });
		expect(state.maps).toHaveLength(1);
	});
});

/* ── Source-level guard: removing the empty-string guard fails CI ──────── */

describe('source contract (mutation backstop)', () => {
	it('parses coordinates through an unset-aware helper, not raw Number()', () => {
		expect(src).toContain('function parseCoordinate(value)');
		expect(src).not.toMatch(/Number\((lat|lng)Input\.value\)/);
	});
	it('mount-restore only seeds a draft when both inputs carry real values', () => {
		expect(src).toMatch(/seedLat\s*=\s*parseCoordinate\(latInput\.value\)/);
		expect(src).toMatch(/seedLng\s*=\s*parseCoordinate\(lngInput\.value\)/);
	});
	it('every Leaflet mount decorates attribution links after adding tiles', () => {
		expect(src).toContain('function decorateAttributionLinks(host)');
		expect((src.match(/\t\tdecorateAttributionLinks\(host\);/g) || [])).toHaveLength(3);
	});
});
