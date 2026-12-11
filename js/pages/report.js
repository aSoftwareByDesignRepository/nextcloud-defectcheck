/**
 * DefectCheck public reporter — fetches the form descriptor, renders
 * fields, stages photo uploads, submits idempotently, then offers the
 * post-submit tracking opt-in. No framework — the page must stay light
 * for low-end phones on bad networks.
 */
(function () {
	'use strict';

	var root = document.querySelector('.dfc-public');
	if (!root) { return; }

	var API = {
		form: root.getAttribute('data-api-form'),
		submit: root.getAttribute('data-api-submit'),
		attach: root.getAttribute('data-api-attach'),
		tracking: root.getAttribute('data-api-tracking')
	};

	var els = {
		title: document.getElementById('dfc-form-title'),
		desc: document.getElementById('dfc-form-description'),
		privacy: document.getElementById('dfc-privacy-note'),
		form: document.getElementById('dfc-report-form'),
		fields: document.getElementById('dfc-fields'),
		error: document.getElementById('dfc-form-error'),
		status: document.getElementById('dfc-form-status'),
		submit: document.getElementById('dfc-submit-btn'),
		contactDetails: document.getElementById('dfc-contact-details'),
		contactEmail: document.getElementById('dfc-contact-email'),
		contactName: document.getElementById('dfc-contact-name'),
		hpInput: document.getElementById('dfc-hp-input'),
		success: document.getElementById('dfc-success'),
		successTitle: document.getElementById('dfc-success-title'),
		refCode: document.getElementById('dfc-ref-code'),
		ticketLine: document.getElementById('dfc-ticket-line'),
		ticketNumber: document.getElementById('dfc-ticket-number'),
		successCustom: document.getElementById('dfc-success-custom'),
		trackDetails: document.getElementById('dfc-track-details'),
		trackEmail: document.getElementById('dfc-track-email'),
		trackBtn: document.getElementById('dfc-track-btn'),
		trackDone: document.getElementById('dfc-track-done'),
		trackError: document.getElementById('dfc-track-email-error'),
		unavailable: document.getElementById('dfc-unavailable')
	};

	var state = {
		descriptor: null,
		idempotencyKey: null,
		// tempId -> {token, fileName}; the submit maps photo answers + the
		// flat attachments list from this registry.
		staged: {},
		submitting: false,
		referenceCode: null,
		trackingToken: ''
	};

	function t(text) {
		return typeof window.t === 'function' ? window.t('defectcheck', text) : text;
	}

	function announce(msg, isError) {
		if (isError) {
			els.error.textContent = msg;
			els.error.hidden = false;
			els.error.focus();
		} else {
			els.status.textContent = msg;
		}
	}

	function clearError() {
		els.error.hidden = true;
		els.error.textContent = '';
	}

	function fieldError(key, msg) {
		var el = document.getElementById('dfc-err-' + key);
		var input = document.getElementById('dfc-field-' + key);
		if (el) {
			el.textContent = msg;
			el.hidden = false;
		}
		if (input) {
			input.setAttribute('aria-invalid', 'true');
		}
	}

	function clearFieldErrors() {
		root.querySelectorAll('.dfc-field-error').forEach(function (el) {
			el.hidden = true;
			el.textContent = '';
		});
		root.querySelectorAll('[aria-invalid]').forEach(function (el) {
			el.removeAttribute('aria-invalid');
		});
	}

	function mintKey() {
		var bytes = new Uint8Array(24);
		crypto.getRandomValues(bytes);
		var alphabet = 'ABCDEFGHJKMNPQRSTVWXYZabcdefghijkmnpqrstuvwxyz23456789';
		var out = '';
		for (var i = 0; i < bytes.length; i++) {
			out += alphabet[bytes[i] % alphabet.length];
		}
		return out;
	}

	function fetchJson(url, options) {
		return fetch(url, Object.assign({
			headers: { 'Accept': 'application/json' },
			credentials: 'same-origin'
		}, options)).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (body) {
				return { status: res.status, body: body };
			});
		});
	}

	function postJson(url, payload) {
		return fetchJson(url, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
			body: JSON.stringify(payload)
		});
	}

	/* ── Form loading ─────────────────────────────────────────────── */

	function loadForm() {
		return fetchJson(API.form).then(function (res) {
			if (res.status !== 200 || !res.body.success || !res.body.form) {
				throw new Error('form_unavailable');
			}
			return res.body;
		});
	}

	function render(descriptor) {
		state.descriptor = descriptor;
		var form = descriptor.form;
		document.title = form.title || t('Report a defect');
		els.title.textContent = form.title || '';
		els.desc.textContent = form.description || '';
		els.desc.hidden = !form.description;
		els.privacy.textContent = form.privacy || '';
		els.privacy.hidden = !form.privacy;
		els.contactDetails.hidden = !form.contactAllowed;
		els.hpInput.name = resHoneypot(descriptor);
		state.idempotencyKey = mintKey();
		state.staged = {};

		els.fields.innerHTML = '';
		form.fields.forEach(function (field) {
			els.fields.appendChild(renderField(field));
		});
		els.form.hidden = false;
		els.success.hidden = true;
	}

	function resHoneypot(descriptor) {
		return typeof descriptor.honeypotField === 'string' && descriptor.honeypotField !== ''
			? descriptor.honeypotField
			: 'dfc_hp';
	}

	/* ── Field rendering ──────────────────────────────────────────── */

	function renderField(field) {
		var wrap = document.createElement('div');
		wrap.className = 'dfc-field';
		var id = 'dfc-field-' + field.key;
		var errId = 'dfc-err-' + field.key;

		var label = document.createElement('label');
		label.setAttribute('for', id);
		label.textContent = field.label;
		if (field.required) {
			var star = document.createElement('span');
			star.className = 'dfc-required';
			star.setAttribute('aria-hidden', 'true');
			star.textContent = ' *';
			label.appendChild(star);
		}
		wrap.appendChild(label);

		var input;
		switch (field.type) {
			case 'textarea':
				input = document.createElement('textarea');
				input.rows = 4;
				input.maxLength = 5000;
				break;
			case 'number':
				input = document.createElement('input');
				input.type = 'number';
				if (field.config && field.config.min !== undefined) { input.min = field.config.min; }
				if (field.config && field.config.max !== undefined) { input.max = field.config.max; }
				break;
			case 'date':
				input = document.createElement('input');
				input.type = 'date';
				break;
			case 'email':
				input = document.createElement('input');
				input.type = 'email';
				input.autocomplete = 'email';
				break;
			case 'phone':
				input = document.createElement('input');
				input.type = 'tel';
				input.autocomplete = 'tel';
				break;
			case 'select':
				input = document.createElement('select');
				var blank = document.createElement('option');
				blank.value = '';
				blank.textContent = t('Choose…');
				input.appendChild(blank);
				(field.options || []).forEach(function (opt) {
					var o = document.createElement('option');
					o.value = opt.value;
					o.textContent = opt.label;
					input.appendChild(o);
				});
				break;
			case 'radio':
				input = renderChoiceList(field, 'radio');
				break;
			case 'multiselect':
				input = renderChoiceList(field, 'checkbox');
				break;
			case 'checkbox':
				input = renderSingleCheckbox(field, id);
				break;
			case 'photo':
				input = renderPhotoField(field, id, errId);
				break;
			case 'location':
				input = renderLocationField(field, id);
				break;
			default:
				input = document.createElement('input');
				input.type = 'text';
				input.maxLength = 500;
		}

		if (input.nodeType) {
			if (!input.id) { input.id = id; }
			if (field.placeholder && (input.tagName === 'INPUT' || input.tagName === 'TEXTAREA')) {
				input.placeholder = field.placeholder;
			}
			input.setAttribute('aria-describedby', errId + (field.help ? ' dfc-help-' + field.key : ''));
			wrap.appendChild(input);
		}

		if (field.help) {
			var help = document.createElement('p');
			help.className = 'dfc-hint';
			help.id = 'dfc-help-' + field.key;
			help.textContent = field.help;
			wrap.appendChild(help);
		}

		var err = document.createElement('p');
		err.className = 'dfc-field-error';
		err.id = errId;
		err.setAttribute('role', 'alert');
		err.hidden = true;
		wrap.appendChild(err);
		return wrap;
	}

	function renderChoiceList(field, kind) {
		var box = document.createElement('div');
		box.className = 'dfc-choices';
		box.id = 'dfc-field-' + field.key;
		box.setAttribute('role', 'group');
		(field.options || []).forEach(function (opt, i) {
			var item = document.createElement('label');
			item.className = 'dfc-choice';
			var cb = document.createElement('input');
			cb.type = kind === 'radio' ? 'radio' : 'checkbox';
			cb.name = 'dfc-' + field.key + (kind === 'radio' ? '' : '[]');
			cb.value = opt.value;
			cb.id = 'dfc-field-' + field.key + '-' + i;
			var span = document.createElement('span');
			span.textContent = opt.label;
			item.appendChild(cb);
			item.appendChild(span);
			box.appendChild(item);
		});
		return box;
	}

	function renderSingleCheckbox(field, id) {
		var item = document.createElement('label');
		item.className = 'dfc-choice';
		var cb = document.createElement('input');
		cb.type = 'checkbox';
		cb.id = id;
		cb.name = 'dfc-' + field.key;
		cb.value = '1';
		var span = document.createElement('span');
		span.className = 'dfc-sr-only';
		span.textContent = field.label;
		item.appendChild(cb);
		item.appendChild(span);
		return item;
	}

	function renderPhotoField(field, id, errId) {
		var box = document.createElement('div');
		box.className = 'dfc-photo';
		var input = document.createElement('input');
		input.type = 'file';
		input.id = id;
		input.accept = 'image/jpeg,image/png,image/webp,image/heic,image/heif';
		input.multiple = true;
		var tiles = document.createElement('div');
		tiles.className = 'dfc-photo-tiles';
		tiles.id = id + '-tiles';
		input.addEventListener('change', function () {
			Array.prototype.forEach.call(input.files, function (file) {
				stageFile(file, field.key, tiles, errId);
			});
			input.value = '';
		});
		box.appendChild(input);
		box.appendChild(tiles);
		return box;
	}

	function renderLocationField(field, id) {
		var box = document.createElement('div');
		box.className = 'dfc-location';
		// Own id — otherwise the caller stamps the canonical field id on this
		// wrapper too, it shadows the hidden input inside (duplicate id) and
		// collectAnswers reads the div → location always submits as null.
		box.id = id + '-widget';
		var mapCfg = state.descriptor && state.descriptor.form ? state.descriptor.form.map : null;

		var hidden = document.createElement('input');
		hidden.type = 'hidden';
		hidden.id = id;

		var readout = document.createElement('p');
		readout.className = 'dfc-hint';
		readout.id = id + '-readout';

		var latEl = null;
		var lngEl = null;
		function syncHidden() {
			var lat = parseFloat(latEl && latEl.value);
			var lng = parseFloat(lngEl && lngEl.value);
			if (Number.isFinite(lat) && Number.isFinite(lng)) {
				hidden.value = lat.toFixed(6) + ',' + lng.toFixed(6);
				readout.textContent = t('Pin set') + ' (' + lat.toFixed(5) + ', ' + lng.toFixed(5) + ')';
			} else {
				hidden.value = '';
			}
		}

		var picker = null;
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'dfc-btn dfc-btn--secondary';
		btn.textContent = t('Use my location');
		btn.addEventListener('click', function () {
			btn.disabled = true;
			readout.textContent = t('Locating…');
			navigator.geolocation.getCurrentPosition(function (pos) {
				if (picker) {
					picker.setDraft(pos.coords.latitude, pos.coords.longitude);
				} else if (latEl && lngEl) {
					latEl.value = pos.coords.latitude.toFixed(7);
					lngEl.value = pos.coords.longitude.toFixed(7);
					syncHidden();
				} else {
					hidden.value = pos.coords.latitude.toFixed(6) + ',' + pos.coords.longitude.toFixed(6);
					readout.textContent = t('Location captured') + ' (' +
						pos.coords.latitude.toFixed(5) + ', ' + pos.coords.longitude.toFixed(5) + ')';
				}
				btn.disabled = false;
			}, function () {
				readout.textContent = t('Could not get your location — check browser permission.');
				btn.disabled = false;
			}, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
		});
		box.appendChild(hidden);

		if (mapCfg) {
			var hint = document.createElement('p');
			hint.className = 'dfc-hint';
			hint.textContent = t('Click the map to drop a pin where the defect is, or use your current location.');
			var host = document.createElement('div');
			host.className = 'dfc-location__map';
			var coords = document.createElement('div');
			coords.className = 'dfc-field-row dfc-location__coords';
			latEl = document.createElement('input');
			latEl.type = 'number'; latEl.step = 'any'; latEl.min = '-90'; latEl.max = '90';
			latEl.setAttribute('aria-label', t('Latitude'));
			lngEl = document.createElement('input');
			lngEl.type = 'number'; lngEl.step = 'any'; lngEl.min = '-180'; lngEl.max = '180';
			lngEl.setAttribute('aria-label', t('Longitude'));
			[latEl, lngEl].forEach(function (inp) {
				inp.className = 'dfc-location__coord';
				inp.addEventListener('change', syncHidden);
				coords.appendChild(inp);
			});
			var manual = document.createElement('details');
			manual.className = 'dfc-location__manual';
			var manualSummary = document.createElement('summary');
			manualSummary.textContent = t('Enter coordinates manually');
			manual.appendChild(manualSummary);
			manual.appendChild(coords);
			box.appendChild(hint);
			box.appendChild(host);
			box.appendChild(btn);
			box.appendChild(manual);
			box.appendChild(readout);
			if (window.DFCGeoMap) {
				window.DFCGeoMap.loadLeaflet().then(function (ok) {
					if (!ok || !host.isConnected) {
						host.textContent = ok ? '' : t('Map could not load — enter the coordinates below.');
						if (!ok) { manual.open = true; }
						return;
					}
					picker = window.DFCGeoMap.mountPinPicker({
						host: host,
						latInput: latEl,
						lngInput: lngEl,
						onDraft: syncHidden,
						tileUrl: mapCfg.tileUrl,
						attribution: mapCfg.attribution,
						centerLat: mapCfg.center && mapCfg.center[0],
						centerLng: mapCfg.center && mapCfg.center[1],
						zoom: mapCfg.zoom
					});
				});
			}
			return box;
		}

		// No map configured — geolocation button + captured readout only.
		box.appendChild(btn);
		box.appendChild(readout);
		return box;
	}

	/* ── Staged uploads ───────────────────────────────────────────── */

	function stageFile(file, fieldKey, tiles, errId) {
		var tile = document.createElement('div');
		tile.className = 'dfc-photo-tile';
		var label = document.createElement('span');
		label.className = 'dfc-photo-tile__name';
		label.textContent = file.name;
		var status = document.createElement('span');
		status.className = 'dfc-photo-tile__status';
		status.textContent = t('Uploading…');
		var removeBtn = document.createElement('button');
		removeBtn.type = 'button';
		removeBtn.className = 'dfc-photo-tile__remove';
		removeBtn.textContent = t('Remove');
		removeBtn.disabled = true;
		tile.appendChild(label);
		tile.appendChild(status);
		tile.appendChild(removeBtn);
		tiles.appendChild(tile);

		var fd = new FormData();
		fd.append('file', file, file.name);
		fd.append('fieldKey', fieldKey);
		fetch(API.attach, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (res) { return res.json().then(function (b) { return { status: res.status, body: b }; }); })
			.then(function (res) {
				if (res.status >= 200 && res.status < 300 && res.body.success) {
					state.staged[res.body.tempId] = { token: res.body.uploadToken, fileName: res.body.fileName, fieldKey: fieldKey };
					tile.dataset.tempId = res.body.tempId;
					status.textContent = t('Ready');
					removeBtn.disabled = false;
					removeBtn.addEventListener('click', function () {
						delete state.staged[res.body.tempId];
						tile.remove();
					});
				} else {
					var msg = (res.body.fields && res.body.fields.file) || res.body.message || t('Upload failed.');
					status.textContent = msg;
					tile.classList.add('dfc-photo-tile--error');
					var e = document.getElementById(errId);
					if (e) { e.textContent = msg; e.hidden = false; }
				}
			})
			.catch(function () {
				status.textContent = t('Upload failed.');
				tile.classList.add('dfc-photo-tile--error');
			});
	}

	/* ── Answer collection ────────────────────────────────────────── */

	function collectAnswers() {
		var answers = {};
		(state.descriptor.form.fields || []).forEach(function (field) {
			var key = field.key;
			switch (field.type) {
				case 'textarea':
				case 'text':
				case 'email':
				case 'phone':
					answers[key] = (document.getElementById('dfc-field-' + key) || {}).value || '';
					break;
				case 'number':
					var nv = (document.getElementById('dfc-field-' + key) || {}).value;
					answers[key] = nv === '' ? null : nv;
					break;
				case 'date':
					answers[key] = (document.getElementById('dfc-field-' + key) || {}).value || null;
					break;
				case 'select':
					answers[key] = (document.getElementById('dfc-field-' + key) || {}).value || null;
					break;
				case 'radio':
					var r = root.querySelector('input[name="dfc-' + key + '"]:checked');
					answers[key] = r ? r.value : null;
					break;
				case 'multiselect':
					var vals = [];
					root.querySelectorAll('input[name="dfc-' + key + '\\[\\]"]:checked').forEach(function (cb) {
						vals.push(cb.value);
					});
					answers[key] = vals;
					break;
				case 'checkbox':
					answers[key] = !!(document.getElementById('dfc-field-' + key) || {}).checked;
					break;
				case 'location':
					var lv = (document.getElementById('dfc-field-' + key) || {}).value || '';
					if (lv.indexOf(',') > 0) {
						var parts = lv.split(',');
						answers[key] = { lat: parseFloat(parts[0]), lng: parseFloat(parts[1]) };
					} else {
						answers[key] = null;
					}
					break;
				case 'photo':
					var ids = [];
					Object.keys(state.staged).forEach(function (tempId) {
						if (state.staged[tempId].fieldKey === key) { ids.push(tempId); }
					});
					answers[key] = ids;
					break;
			}
		});
		return answers;
	}

	function attachmentsPayload() {
		return Object.keys(state.staged).map(function (tempId) {
			return { tempId: tempId, token: state.staged[tempId].token };
		});
	}

	/* ── Submit ───────────────────────────────────────────────────── */

	els.form.addEventListener('submit', function (ev) {
		ev.preventDefault();
		if (state.submitting || !state.descriptor) { return; }
		state.submitting = true;
		els.submit.disabled = true;
		clearError();
		clearFieldErrors();
		announce(t('Sending…'));

		var payload = {
			schemaVersion: state.descriptor.form.schemaVersion,
			idempotencyKey: state.idempotencyKey,
			answers: collectAnswers(),
			attachments: attachmentsPayload()
		};
		payload[state.descriptor.honeypotField || 'dfc_hp'] = els.hpInput.value;
		if (!els.contactDetails.hidden) {
			var email = els.contactEmail.value.trim();
			var name = els.contactName.value.trim();
			if (email !== '' || name !== '') {
				payload.contact = {};
				if (email !== '') { payload.contact.email = email; }
				if (name !== '') { payload.contact.name = name; }
			}
		}

		postJson(API.submit, payload).then(function (res) {
			state.submitting = false;
			els.submit.disabled = false;
			if (res.status === 200 && res.body.success) {
				showSuccess(res.body);
				return;
			}
			if (res.status === 409 && res.body.error === 'schema_changed') {
				announce(t('This form was updated — reloading…'), true);
				loadForm().then(render).catch(showUnavailable);
				return;
			}
			if (res.status === 429) {
				announce(res.body.message || t('Too many requests — please wait a moment.'), true);
				return;
			}
			if (res.body && res.body.fields) {
				Object.keys(res.body.fields).forEach(function (key) {
					var k = key.replace('contact.', 'contact-');
					fieldError(k, res.body.fields[key]);
				});
			}
			announce((res.body && res.body.message) || t('Something went wrong. Please try again.'), true);
		}).catch(function () {
			state.submitting = false;
			els.submit.disabled = false;
			announce(t('Network error — please check your connection and try again.'), true);
		});
	});

	function showSuccess(body) {
		els.form.hidden = true;
		clearError();
		state.referenceCode = body.referenceCode || '';
		state.trackingToken = body.trackingToken || '';
		els.refCode.textContent = state.referenceCode;
		if (body.ticketNumber) {
			els.ticketNumber.textContent = body.ticketNumber;
			els.ticketLine.hidden = false;
		}
		els.successCustom.textContent = state.descriptor.form.success || '';
		els.successCustom.hidden = !state.descriptor.form.success;
		els.trackDetails.hidden = !state.descriptor.form.contactAllowed;
		els.success.hidden = false;
		els.success.scrollIntoView({ block: 'start' });
		announce(t('Your report was sent.'));
	}

	function showTrackError(msg, invalid) {
		els.trackError.textContent = msg;
		els.trackError.hidden = false;
		els.trackEmail.setAttribute('aria-describedby', 'dfc-track-email-error');
		if (invalid) {
			els.trackEmail.setAttribute('aria-invalid', 'true');
		} else {
			els.trackEmail.removeAttribute('aria-invalid');
		}
	}

	function clearTrackError() {
		els.trackError.hidden = true;
		els.trackError.textContent = '';
		els.trackEmail.removeAttribute('aria-invalid');
		els.trackEmail.removeAttribute('aria-describedby');
	}

	els.trackEmail.addEventListener('input', clearTrackError);

	els.trackBtn.addEventListener('click', function () {
		var email = els.trackEmail.value.trim();
		clearTrackError();
		if (email === '' || email.indexOf('@') < 0) {
			showTrackError(t('Enter a valid e-mail address.'), true);
			return;
		}
		els.trackBtn.disabled = true;
		postJson(API.tracking, { referenceCode: state.referenceCode, email: email, trackingToken: state.trackingToken }).then(function (res) {
			els.trackBtn.disabled = false;
			if (res.status === 200 && res.body.success) {
				els.trackDone.hidden = false;
				els.trackBtn.hidden = true;
				els.trackEmail.disabled = true;
			} else {
				var mismatch = res.status === 404 && res.body && res.body.error === 'NOT_FOUND';
				var fieldMsg = res.body && res.body.fields && res.body.fields.email;
				var msg = mismatch
					? t('Report not found — check the reference code and e-mail address.')
					: (fieldMsg || (res.body && res.body.message) || t('Could not enable tracking.'));
				showTrackError(msg, mismatch || !!fieldMsg);
			}
		}).catch(function () {
			els.trackBtn.disabled = false;
			showTrackError(t('Network error — please try again.'), false);
		});
	});

	function showUnavailable() {
		els.unavailable.hidden = false;
		els.form.hidden = true;
	}

	/* ── Boot ─────────────────────────────────────────────────────── */

	if (!window.fetch || !window.Promise) {
		showUnavailable();
		return;
	}
	loadForm().then(render).catch(showUnavailable);
})();
