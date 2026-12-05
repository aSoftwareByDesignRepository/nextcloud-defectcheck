/**
 * DefectCheck settings pages — access uses kernel directory pickers
 * (never raw uid input), spam limits load via the settings API, license is
 * server-rendered and only wires save/remove here.
 */
(function () {
	'use strict';

	var app = document.getElementById('app-content');
	if (!app) { return; }
	var urls = {};
	try { urls = JSON.parse(app.getAttribute('data-dfc-urls') || '{}'); } catch (e) { urls = {}; }
	var sectionEl = document.querySelector('[data-dfc-section]');
	if (!sectionEl) { return; }
	var section = sectionEl.getAttribute('data-dfc-section');

	var DFC = window.DFC || {};

	function t(text) {
		return typeof window.t === 'function' ? window.t('defectcheck', text) : text;
	}
	function toast(kind, msg) {
		if (DFC.toast) { DFC.toast(kind, msg); }
	}
	function api(path, method, payload) {
		return fetch(path, {
			method: method,
			headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'requesttoken': (OC && OC.requestToken) || '' },
			credentials: 'same-origin',
			body: payload !== undefined ? JSON.stringify(payload) : undefined
		}).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (b) {
				return { status: r.status, body: b };
			});
		});
	}
	function fieldErrors(fields) {
		if (fields && Object.keys(fields).length && window.CheckFieldErrors) {
			window.CheckFieldErrors.markValidationFields(fields);
		}
	}

	var saveBtn = document.getElementById('dfc-settings-save');
	var status = document.getElementById('dfc-settings-status');
	var guard = (saveBtn && DFC.busyGuard) ? DFC.busyGuard(saveBtn) : null;

	/* ---------- access: door mode + directory pickers ---------- */

	var accessState = { admins: [], users: [], groups: [] };

	function bindDirectoryPicker(prefix, stateKey, searchUrl, resultKey) {
		var root = document.getElementById(prefix);
		if (!root || !DFC.initPicker) { return; }
		var input = document.getElementById(prefix + '-search');
		var results = document.getElementById(prefix + '-results');
		var chips = document.getElementById(prefix + '-chips');
		if (!input || !results || !chips) { return; }
		var pre = [];
		try { pre = JSON.parse(root.getAttribute('data-initial') || '[]'); } catch (e) { pre = []; }
		DFC.initPicker({
			input: input,
			results: results,
			chips: chips,
			selected: pre.map(function (u) {
				return { id: u.id, label: (u.displayName || u.id) + (u.missing ? ' (' + t('removed') + ')' : '') };
			}),
			emptyText: t('No matches'),
			errorText: t('Search failed'),
			search: function (term, signal) {
				return fetch(searchUrl + '?search=' + encodeURIComponent(term), {
					headers: { 'Accept': 'application/json', 'requesttoken': (OC && OC.requestToken) || '' },
					credentials: 'same-origin', signal: signal
				}).then(function (r) { return r.json(); }).then(function (b) {
					return ((b && b[resultKey]) || []).map(function (u) {
						return { id: u.id, label: u.displayName || u.id };
					});
				});
			},
			onChange: function (ids) { accessState[stateKey] = ids; }
		});
		accessState[stateKey] = pre.map(function (u) { return u.id; });
	}

	function syncAccessVisibility() {
		var mode = document.getElementById('dfc-access-mode');
		var wrap = document.getElementById('dfc-access-allowlists');
		var failClosed = document.getElementById('dfc-access-failclosed');
		if (mode && wrap) { wrap.hidden = mode.value !== 'restricted'; }
		if (failClosed) {
			var empty = accessState.users.length === 0 && accessState.groups.length === 0;
			failClosed.hidden = !(mode && mode.value === 'restricted' && empty);
		}
	}

	function initAccess() {
		bindDirectoryPicker('dfc-access-groups', 'groups', urls.apiDirectoryGroups || '', 'groups');
		bindDirectoryPicker('dfc-access-users', 'users', urls.apiDirectoryUsers || '', 'users');
		bindDirectoryPicker('dfc-app-admins', 'admins', urls.apiDirectoryUsers || '', 'users');
		var mode = document.getElementById('dfc-access-mode');
		if (mode) { mode.addEventListener('change', syncAccessVisibility); }
		syncAccessVisibility();

		if (!saveBtn) { return; }
		saveBtn.addEventListener('click', function () {
			if (guard && !guard.tryStart()) { return; }
			if (status) { status.textContent = ''; }
			var modeEl = document.getElementById('dfc-access-mode');
			api(urls.apiSettings, 'POST', {
				accessMode: modeEl && modeEl.value === 'restricted' ? 'restricted' : 'open',
				accessGroups: accessState.groups,
				accessUsers: accessState.users,
				appAdmins: accessState.admins
			}).then(function (res) {
				if (guard) { guard.end(); }
				if (res.body.success) {
					if (status) { status.textContent = t('Saved.'); }
					toast('success', t('Access settings saved.'));
					syncAccessVisibility();
				} else {
					fieldErrors(res.body.fields);
					var msg = res.body.message || t('Could not save.');
					if (status) { status.textContent = msg; }
					toast('error', msg);
				}
			}).catch(function () {
				if (guard) { guard.end(); }
				toast('error', t('Network error — please try again.'));
			});
		});
	}

	/* ---------- spam: numeric limits via the settings API ---------- */

	function esc(s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }
	function field(name, label, input) {
		return '<div class="dfc-field"><label for="' + esc(name) + '">' + esc(label) + '</label>' + input +
			'<p class="dfc-field-error" id="err-' + esc(name) + '" role="alert" hidden></p></div>';
	}
	function num(name, val) {
		return '<input type="number" id="' + esc(name) + '" value="' + esc(String(val)) + '" min="1">';
	}

	function initSpam() {
		var body = document.getElementById('dfc-settings-body');
		if (!body || !saveBtn) { return; }
		api(urls.apiSettings, 'GET').then(function (res) {
			if (!res.body.success) {
				body.innerHTML = '<p class="dfc-error">' + esc(t('Could not load settings.')) + '</p>';
				return;
			}
			var s = res.body.settings || {};
			body.innerHTML =
				field('dfc-submit-limit', t('Submissions per IP per hour'), num('dfc-submit-limit', s.submitPerIpHour)) +
				field('dfc-upload-limit', t('Uploads per IP per hour'), num('dfc-upload-limit', s.uploadPerIpHour)) +
				field('dfc-upload-mb', t('Max upload size (MB)'), num('dfc-upload-mb', s.uploadMaxMb)) +
				field('dfc-form-limit', t('Form reads per IP per hour'), num('dfc-form-limit', s.formPerIpHour)) +
				field('dfc-retention', t('Abuse log retention (days)'), num('dfc-retention', s.abuseLogDays)) +
				field('dfc-honeypot', t('Honeypot field name'),
					'<input type="text" id="dfc-honeypot" value="' + esc(s.honeypotField || '') + '" placeholder="dfc_website" pattern="[a-z0-9_]{3,32}">');
		});
		saveBtn.addEventListener('click', function () {
			if (guard && !guard.tryStart()) { return; }
			if (status) { status.textContent = ''; }
			var val = function (id, dflt) {
				var el = document.getElementById(id);
				return parseInt(el && el.value, 10) || dflt;
			};
			api(urls.apiSettings, 'POST', {
				submitPerIpHour: val('dfc-submit-limit', 10),
				uploadPerIpHour: val('dfc-upload-limit', 30),
				uploadMaxMb: val('dfc-upload-mb', 10),
				formPerIpHour: val('dfc-form-limit', 120),
				abuseLogDays: val('dfc-retention', 90),
				honeypotField: ((document.getElementById('dfc-honeypot') || {}).value || '').trim()
			}).then(function (res) {
				if (guard) { guard.end(); }
				if (res.body.success) {
					if (status) { status.textContent = t('Saved.'); }
					toast('success', t('Spam settings saved.'));
				} else {
					fieldErrors(res.body.fields);
					var msg = res.body.message || t('Could not save.');
					if (status) { status.textContent = msg; }
					toast('error', msg);
				}
			}).catch(function () {
				if (guard) { guard.end(); }
				toast('error', t('Network error — please try again.'));
			});
		});
	}

	/* ---------- license: server-rendered, wire save/remove ---------- */

	function licenseFeedback(msg, isError) {
		var box = document.getElementById('dfc-license-feedback');
		if (!box) { return; }
		box.textContent = msg;
		box.hidden = false;
		box.classList.toggle('dfc-license-feedback--error', !!isError);
		box.classList.toggle('dfc-license-feedback--success', !isError);
	}

	function initLicense() {
		var root = document.getElementById('dfc-settings-license');
		if (!root) { return; }
		var keyInput = document.getElementById('dfc-license-key-input');
		var keyError = document.getElementById('dfc-license-key-error');
		var save = document.getElementById('dfc-license-save');
		var remove = document.getElementById('dfc-license-remove');

		function keyFail(msg) {
			if (keyError) { keyError.textContent = msg; keyError.hidden = false; }
			if (keyInput) { keyInput.setAttribute('aria-invalid', 'true'); }
			licenseFeedback(msg, true);
		}
		if (keyInput) {
			keyInput.addEventListener('input', function () {
				keyInput.removeAttribute('aria-invalid');
				if (keyError) { keyError.hidden = true; }
			});
		}
		if (save) {
			var saveGuard = DFC.busyGuard ? DFC.busyGuard(save) : null;
			save.addEventListener('click', function () {
				var key = (keyInput && keyInput.value || '').trim();
				if (key === '') { keyFail(t('Please paste a license key.')); return; }
				if (saveGuard && !saveGuard.tryStart()) { return; }
				api(root.getAttribute('data-api-license'), 'POST', { license: key }).then(function (res) {
					if (saveGuard) { saveGuard.end(); }
					if (res.body.success) {
						licenseFeedback(t('License saved.'), false);
						toast('success', t('License saved.'));
						window.location.reload();
					} else {
						keyFail((res.body.fields && res.body.fields.license) || res.body.message || t('This license key is invalid.'));
					}
				}).catch(function () {
					if (saveGuard) { saveGuard.end(); }
					keyFail(t('Network error — please try again.'));
				});
			});
		}
		if (remove) {
			remove.addEventListener('click', function () {
				var go = DFC.confirmDialog
					? DFC.confirmDialog(t('Remove license'), t('Remove the license? Licensed forms and embeds are disabled until a new key is saved.'), { confirmLabel: t('Remove'), danger: true })
					: Promise.resolve(false);
				go.then(function (ok) {
					if (!ok) { return; }
					api(root.getAttribute('data-api-clear-license'), 'DELETE').then(function (res) {
						if (res.body.success) {
							toast('success', t('License removed.'));
							window.location.reload();
						} else {
							licenseFeedback(res.body.message || t('Could not remove license.'), true);
						}
					});
				});
			});
		}
	}


	/* ---------- map: server-rendered tile source + default view ---------- */

	function initMap() {
		var form = document.getElementById('dfc-map-settings-form');
		var host = document.getElementById('dfc-map-preview');
		if (!form || !host || !saveBtn) { return; }
		var tileUrlEl = document.getElementById('dfc-map-tile-url');
		var attributionEl = document.getElementById('dfc-map-attribution');
		var latEl = document.getElementById('dfc-map-lat');
		var lngEl = document.getElementById('dfc-map-lng');
		var zoomEl = document.getElementById('dfc-map-zoom');
		var resetBtn = document.getElementById('dfc-map-reset-osm');
		var picker = null;
		var mountSeq = 0;
		var reloadTimer = null;
		var osmTileUrl = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
		var osmAttribution = '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a>'; // newtab:ok — DFCGeoMap decorates rendered attribution anchors with the localized sr-only hint

		function val(el) { return el ? el.value : ''; }
		function tileTemplateUsable() {
			var v = val(tileUrlEl).trim();
			return v.indexOf('https://') === 0 && v.indexOf('{z}') !== -1 && v.indexOf('{x}') !== -1 && v.indexOf('{y}') !== -1;
		}
		function mountPreview() {
			if (!window.DFCGeoMap) {
				host.className = 'dfc-geo-map dfc-geo-map--unavailable';
				host.setAttribute('role', 'status');
				host.textContent = t('Map could not load. Enter latitude and longitude manually.');
				return;
			}
			var seq = ++mountSeq;
			if (picker) {
				try { picker.destroy(); } catch (e) { /* ignore */ }
				picker = null;
			}
			host.textContent = '';
			window.DFCGeoMap.loadLeaflet().then(function () {
				if (seq !== mountSeq || !host.isConnected) { return; }
				picker = window.DFCGeoMap.mountPinPicker({
					host: host,
					latInput: latEl,
					lngInput: lngEl,
					zoomInput: zoomEl,
					tileUrl: val(tileUrlEl).trim(),
					attribution: val(attributionEl).trim(),
					centerLat: parseFloat(val(latEl)),
					centerLng: parseFloat(val(lngEl)),
					zoom: parseInt(val(zoomEl), 10)
				});
			});
		}
		function scheduleTilePreviewReload() {
			if (reloadTimer) { window.clearTimeout(reloadTimer); }
			reloadTimer = window.setTimeout(function () {
				if (tileTemplateUsable()) { mountPreview(); }
			}, 350);
		}

		if (tileUrlEl) { tileUrlEl.addEventListener('change', scheduleTilePreviewReload); }
		if (attributionEl) { attributionEl.addEventListener('change', scheduleTilePreviewReload); }
		if (resetBtn) {
			resetBtn.addEventListener('click', function () {
				if (tileUrlEl) { tileUrlEl.value = osmTileUrl; }
				if (attributionEl) { attributionEl.value = osmAttribution; }
				if (status) { status.textContent = t('Recommended values filled in — save to apply them.'); }
				mountPreview();
			});
		}
		mountPreview();

		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			if (guard && !guard.tryStart()) { return; }
			if (status) { status.textContent = ''; }
			api(urls.apiSettings, 'POST', {
				mapTileUrl: val(tileUrlEl).trim(),
				mapTileAttribution: val(attributionEl).trim(),
				mapCenterLat: parseFloat(val(latEl)),
				mapCenterLng: parseFloat(val(lngEl)),
				mapZoom: parseInt(val(zoomEl), 10)
			}).then(function (res) {
				if (guard) { guard.end(); }
				if (res.body.success) {
					var saved = res.body.settings || {};
					if (tileUrlEl && saved.mapTileUrl) { tileUrlEl.value = saved.mapTileUrl; }
					if (attributionEl && saved.mapTileAttribution) { attributionEl.value = saved.mapTileAttribution; }
					if (status) { status.textContent = t('Saved.'); }
					toast('success', t('Map settings saved.'));
					mountPreview();
				} else {
					fieldErrors(res.body.fields);
					var msg = res.body.message || t('Could not save.');
					if (status) { status.textContent = msg; }
					toast('error', msg);
				}
			}).catch(function () {
				if (guard) { guard.end(); }
				toast('error', t('Network error — please try again.'));
			});
		});
	}
	if (section === 'access') { initAccess(); }
	else if (section === 'spam') { initSpam(); }
	else if (section === 'license') { initLicense(); }
	else if (section === 'map') { initMap(); }
})();
