/**
 * DefectCheck admin — form list + builder on the admin REST API.
 * All mutation endpoints return {form}; the list + license state come
 * from GET /admin/forms.
 */
(function () {
	'use strict';

	var app = document.getElementById('app-content');
	if (!app) { return; }
	var urls = {};
	try { urls = JSON.parse(app.getAttribute('data-dfc-urls') || '{}'); } catch (e) { urls = {}; }

	var state = { forms: [], license: null, presets: [], current: null, categories: [] };

	function t(en, de) { return (document.documentElement.lang || 'en').slice(0, 2) === 'de' ? de : en; }

	function url(key, id) {
		var u = urls[key] || '';
		return id !== undefined ? u.replace('__ID__', String(id)) : u;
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

	function notify(msg, isErr) {
		if (window.DfcToasts) { window.DfcToasts.show(msg, isErr ? 'error' : 'success'); return; }
		var region = document.getElementById(isErr ? 'dfc-alert-region' : 'dfc-live-region');
		if (region) { region.textContent = msg; }
	}

	function esc(s) {
		var d = document.createElement('div');
		d.textContent = String(s);
		return d.innerHTML;
	}

	function load() {
		api(urls.apiForms, 'GET').then(function (res) {
			if (!res.body.success) { notify(t('Could not load forms.', 'Formulare konnten nicht geladen werden.'), true); return; }
			state.forms = res.body.forms || [];
			state.license = res.body.license || null;
			state.presets = res.body.presets || [];
			renderList();
		});
		api(urls.apiCategories, 'GET').then(function (res) {
			state.categories = (res.body && res.body.categories) || [];
		});
	}

	function renderList() {
		var list = document.getElementById('dfc-forms-list');
		if (!list) { return; }
		if (state.forms.length === 0) {
			list.innerHTML = '<p class="dfc-hint">' + esc(t('No forms yet — create one or start from a preset below.', 'Noch keine Formulare — legen Sie eines an oder nutzen Sie eine Vorlage.')) + '</p>';
		} else {
			list.innerHTML = state.forms.map(function (f) {
				var title = (f.title && (f.title.en || Object.values(f.title)[0])) || f.slug;
				var badges = [];
				if (f.published) {
					badges.push('<span class="dfc-badge dfc-badge--success">' + esc(t('Published', 'Veröffentlicht')) + '</span>');
				} else {
					badges.push('<span class="dfc-badge dfc-badge--neutral">' + esc(t('Draft', 'Entwurf')) + '</span>');
				}
				if (!f.enabled) { badges.push('<span class="dfc-badge dfc-badge--warning">' + esc(t('Disabled', 'Deaktiviert')) + '</span>'); }
				return '<div class="dfc-list-row" data-form-id="' + f.id + '">' +
					'<div class="dfc-list-row__main"><strong>' + esc(title) + '</strong>' +
					'<span class="dfc-hint">' + esc(f.slug) + ' · ' + esc(t('%d reports', '%d Meldungen').replace('%d', f.reportCount)) + '</span></div>' +
					'<div class="dfc-list-row__badges">' + badges.join('') + '</div>' +
					'<div class="dfc-list-row__actions">' +
					'<button type="button" class="dfc-btn dfc-btn--secondary" data-act="edit">' + esc(t('Edit', 'Bearbeiten')) + '</button>' +
					'<a class="dfc-btn dfc-btn--secondary" target="_blank" rel="noopener" href="' + esc((urls.publicForm || '').replace('__SLUG__', f.slug)) + '">' + esc(t('Open', 'Öffnen')) + '</a>' +
					'<button type="button" class="dfc-btn dfc-btn--danger" data-act="delete">' + esc(t('Delete', 'Löschen')) + '</button>' +
					'</div></div>';
			}).join('');
			list.querySelectorAll('[data-act="edit"]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					var id = parseInt(btn.closest('.dfc-list-row').dataset.formId, 10);
					openEditor(id);
				});
			});
			list.querySelectorAll('[data-act="delete"]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					var row = btn.closest('.dfc-list-row');
					var id = parseInt(row.dataset.formId, 10);
					var form = state.forms.filter(function (x) { return x.id === id; })[0];
					var title = (form && form.title && (form.title.en || Object.values(form.title)[0])) || (form ? form.slug : '');
					confirmDeleteForm(id, title, form ? form.reportCount : 0);
				});
			});
		}
		var presets = document.getElementById('dfc-presets');
		var cards = document.getElementById('dfc-preset-cards');
		if (presets && cards) {
			presets.hidden = state.presets.length === 0;
			cards.innerHTML = state.presets.map(function (p) {
				return '<div class="dfc-card"><h4>' + esc(p.label) + '</h4><p class="dfc-hint">' + esc(p.description) + '</p>' +
					'<button type="button" class="dfc-btn dfc-btn--secondary" data-preset="' + esc(p.id) + '">' + esc(t('Use preset', 'Vorlage nutzen')) + '</button></div>';
			}).join('');
			cards.querySelectorAll('[data-preset]').forEach(function (btn) {
				btn.addEventListener('click', function () { importPreset(btn.dataset.preset); });
			});
		}
	}

	function confirmDeleteForm(id, title, reportCount) {
		var message = reportCount > 0
			? t('Delete the form “%s”? Its %d existing reports are kept but lose their form link — they will show as orphaned.', 'Formular „%s“ löschen? Die %d vorhandenen Meldungen bleiben erhalten, verlieren aber ihre Formular-Verknüpfung — sie werden als verwaist angezeigt.')
				.replace('%s', title).replace('%d', reportCount)
			: t('Delete the form “%s”?', 'Formular „%s“ löschen?').replace('%s', title);
		var go = window.DFC && window.DFC.confirmDialog
			? window.DFC.confirmDialog(t('Delete form', 'Formular löschen'), message, { confirmLabel: t('Delete', 'Löschen'), danger: true })
			: Promise.resolve(false);
		go.then(function (ok) {
			if (!ok) { return; }
			api(url('apiFormDelete', id), 'DELETE').then(function (res) {
				if (res.body.success) {
					notify(t('Form deleted.', 'Formular gelöscht.'));
					load();
				} else {
					showErrors(res.body);
				}
			});
		});
	}

	function importPreset(presetId) {
		// Import directly under the preset slug; on collision append -2, -3…
		var trySlug = function (slug) {
			return api(urls.apiPreset.replace('__PRESET__', presetId), 'POST', { slug: slug }).then(function (res) {
				if (res.body.success) {
					notify(t('Preset imported — edit it to adjust texts and fields.', 'Vorlage importiert — zum Anpassen bearbeiten.'));
					load();
					openEditor(res.body.form.id);
					return;
				}
				if (res.body.fields && res.body.fields.slug) {
					var next = slug.match(/-\d+$/) ? slug.replace(/-\d+$/, function (m) { return '-' + (parseInt(m.slice(1), 10) + 1); }) : slug + '-2';
					return trySlug(next);
				}
				showErrors(res.body);
			});
		};
		trySlug(presetId);
	}

	var FIELD_TYPES = ['text', 'textarea', 'number', 'date', 'select', 'radio', 'checkbox', 'email', 'phone', 'multiselect', 'photo', 'location'];
	var ADVANCED = { phone: true, multiselect: true, location: true };

	function openEditor(id) {
		var done = function (form) {
			state.current = form || { slug: '', title: { en: '', de: '' }, fields: [], published: false, enabled: true, contactAllowed: true, attachmentsAllowed: true, locationAllowed: false, defaultPriority: 'normal', categoryId: 0 };
			renderEditor();
			var dlg = document.getElementById('dfc-form-dialog');
			if (dlg && typeof dlg.showModal === 'function') { dlg.showModal(); }
		};
		if (id === null) { done(null); return; }
		api(url('apiFormItem', id), 'GET').then(function (res) {
			if (res.body.success && res.body.form) { done(res.body.form); }
			else { notify(t('Could not load the form.', 'Formular konnte nicht geladen werden.'), true); }
		});
	}

	function renderEditor() {
		var f = state.current;
		var isNew = !f.id;
		document.getElementById('dfc-form-dialog-title').textContent = isNew ? t('New form', 'Neues Formular') : t('Edit form', 'Formular bearbeiten');
		var catOptions = '<option value="0">' + esc(t('Default category', 'Standardkategorie')) + '</option>' +
			state.categories.map(function (c) { return '<option value="' + esc(c.key) + '"' + '>' + esc(c.label) + '</option>'; }).join('');

		var fieldsHtml = (f.fields || []).map(function (field, i) {
			return '<fieldset class="dfc-editor-field" data-idx="' + i + '">' +
				'<legend>' + esc(t('Field %d', 'Feld %d').replace('%d', i + 1)) + '</legend>' +
				'<div class="dfc-grid">' +
				'<label>' + esc(t('Key', 'Schlüssel')) + '<input type="text" data-f="key" value="' + esc(field.key || '') + '" required pattern="[a-z][a-z0-9_]*"></label>' +
				'<label>' + esc(t('Type', 'Typ')) + '<select data-f="type">' + FIELD_TYPES.map(function (ty) {
					var dis = ADVANCED[ty] && state.license && !state.license.licensed;
					return '<option value="' + ty + '"' + (field.type === ty ? ' selected' : '') + (dis ? ' disabled' : '') + '>' + ty + (dis ? ' (DFC2)' : '') + '</option>';
				}).join('') + '</select></label>' +
				'<label>' + esc(t('Label (EN)', 'Beschriftung (EN)')) + '<input type="text" data-f="label-en" value="' + esc((field.label && field.label.en) || '') + '" required></label>' +
				'<label>' + esc(t('Label (DE)', 'Beschriftung (DE)')) + '<input type="text" data-f="label-de" value="' + esc((field.label && field.label.de) || '') + '"></label>' +
				'<label>' + esc(t('Options (EN, comma-separated)', 'Optionen (EN, kommagetrennt)')) + '<input type="text" data-f="options-en" value="' + esc(((field.options && field.options.en) || []).join(', ')) + '"></label>' +
				'<label>' + esc(t('Options (DE)', 'Optionen (DE)')) + '<input type="text" data-f="options-de" value="' + esc(((field.options && field.options.de) || []).join(', ')) + '"></label>' +
				'<label class="dfc-inline"><input type="checkbox" data-f="required"' + (field.required ? ' checked' : '') + '> ' + esc(t('Required', 'Pflichtfeld')) + '</label>' +
				'<button type="button" class="dfc-btn dfc-btn--secondary" data-act="remove-field">' + esc(t('Remove', 'Entfernen')) + '</button>' +
				'</div></fieldset>';
		}).join('');

		document.getElementById('dfc-editor-body').innerHTML =
			'<div class="dfc-grid">' +
			'<label>' + esc(t('Slug (public URL)', 'Slug (öffentliche URL)')) + '<input type="text" id="dfc-ed-slug" value="' + esc(f.slug || '') + '" required' + (f.published ? ' disabled' : '') + '></label>' +
			'<label>' + esc(t('Title (EN)', 'Titel (EN)')) + '<input type="text" id="dfc-ed-title-en" value="' + esc((f.title && f.title.en) || '') + '" required></label>' +
			'<label>' + esc(t('Title (DE)', 'Titel (DE)')) + '<input type="text" id="dfc-ed-title-de" value="' + esc((f.title && f.title.de) || '') + '"></label>' +
			'<label>' + esc(t('Category', 'Kategorie')) + '<select id="dfc-ed-category">' + catOptions + '</select></label>' +
			'<label>' + esc(t('Priority', 'Priorität')) + '<select id="dfc-ed-priority">' +
				['low', 'normal', 'high'].map(function (p) { return '<option' + (f.defaultPriority === p ? ' selected' : '') + '>' + p + '</option>'; }).join('') + '</select></label>' +
			'<label class="dfc-inline"><input type="checkbox" id="dfc-ed-contact"' + (f.contactAllowed ? ' checked' : '') + '> ' + esc(t('Allow contact opt-in', 'Kontakt-Opt-in erlauben')) + '</label>' +
			'<label class="dfc-inline"><input type="checkbox" id="dfc-ed-attach"' + (f.attachmentsAllowed ? ' checked' : '') + '> ' + esc(t('Allow attachments', 'Anhänge erlauben')) + '</label>' +
			'<label class="dfc-inline"><input type="checkbox" id="dfc-ed-location"' + (f.locationAllowed ? ' checked' : '') + '> ' + esc(t('Allow location', 'Standort erlauben')) + '</label>' +
			'</div>' +
			'<h4>' + esc(t('Fields', 'Felder')) + '</h4>' +
			'<div id="dfc-ed-fields">' + fieldsHtml + '</div>' +
			'<button type="button" class="dfc-btn dfc-btn--secondary" id="dfc-ed-add-field">' + esc(t('Add field', 'Feld hinzufügen')) + '</button>' +
			'<div class="dfc-dialog__actions dfc-dialog__actions--top">' +
			(f.id ? '<button type="button" class="dfc-btn dfc-btn--secondary" id="dfc-ed-publish">' + (f.published ? esc(t('Unpublish', 'Zurücknehmen')) : esc(t('Publish', 'Veröffentlichen'))) + '</button>' : '') +
			(f.id ? '<button type="button" class="dfc-btn dfc-btn--secondary" id="dfc-ed-enabled">' + (f.enabled ? esc(t('Disable', 'Deaktivieren')) : esc(t('Enable', 'Aktivieren'))) + '</button>' : '') +
			'</div>';

		var addBtn = document.getElementById('dfc-ed-add-field');
		if (addBtn) {
			addBtn.addEventListener('click', function () {
				readEditorIntoState();
				state.current.fields.push({ key: 'field_' + (state.current.fields.length + 1), type: 'text', label: { en: '', de: '' }, required: false });
				renderEditor();
			});
		}
		document.querySelectorAll('[data-act="remove-field"]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				readEditorIntoState();
				state.current.fields.splice(parseInt(btn.closest('.dfc-editor-field').dataset.idx, 10), 1);
				renderEditor();
			});
		});
		var pub = document.getElementById('dfc-ed-publish');
		if (pub) { pub.addEventListener('click', togglePublish); }
		var en = document.getElementById('dfc-ed-enabled');
		if (en) { en.addEventListener('click', toggleEnabled); }
	}

	function readEditorIntoState() {
		var f = state.current;
		f.slug = (document.getElementById('dfc-ed-slug') || {}).value || f.slug;
		f.title = {
			en: (document.getElementById('dfc-ed-title-en') || {}).value || '',
			de: (document.getElementById('dfc-ed-title-de') || {}).value || ''
		};
		f.contactAllowed = !!(document.getElementById('dfc-ed-contact') || {}).checked;
		f.attachmentsAllowed = !!(document.getElementById('dfc-ed-attach') || {}).checked;
		f.locationAllowed = !!(document.getElementById('dfc-ed-location') || {}).checked;
		f.defaultPriority = (document.getElementById('dfc-ed-priority') || {}).value || 'normal';
		var catSel = document.getElementById('dfc-ed-category');
		f.categoryId = catSel ? parseInt(catSel.value, 10) || 0 : 0;
		f.fields = Array.prototype.map.call(document.querySelectorAll('.dfc-editor-field'), function (fs) {
			var get = function (sel) { var el = fs.querySelector('[data-f="' + sel + '"]'); return el ? el.value : ''; };
			var chk = fs.querySelector('[data-f="required"]');
			var parseOpts = function (v) { return v.split(',').map(function (s) { return s.trim(); }).filter(Boolean); };
			var label = { en: get('label-en') };
			if (get('label-de') !== '') { label.de = get('label-de'); }
			var field = { key: get('key'), type: get('type'), label: label, required: chk ? chk.checked : false };
			var oen = parseOpts(get('options-en')), ode = parseOpts(get('options-de'));
			if (oen.length > 0) {
				field.options = { en: oen };
				if (ode.length > 0) { field.options.de = ode; }
			}
			return field;
		});
	}

	function showErrors(body) {
		var msg = (body && body.message) || t('Could not save.', 'Speichern fehlgeschlagen.');
		if (body && body.fields) {
			var parts = [];
			Object.keys(body.fields).forEach(function (k) { parts.push(k + ': ' + body.fields[k]); });
			msg = parts.join(' · ') || msg;
		}
		notify(msg, true);
	}

	function saveEditor() {
		readEditorIntoState();
		var f = state.current;
		var isNew = !f.id;
		var payload = {
			slug: f.slug,
			title: f.title,
			categoryId: f.categoryId,
			defaultPriority: f.defaultPriority,
			contactAllowed: f.contactAllowed,
			attachmentsAllowed: f.attachmentsAllowed,
			locationAllowed: f.locationAllowed
		};
		var fieldsPayload = { fields: f.fields };
		var chain;
		if (isNew) {
			chain = api(urls.apiForms, 'POST', payload).then(function (res) {
				if (!res.body.success) { showErrors(res.body); return null; }
				var id = res.body.form.id;
				return api(url('apiFormFields', id), 'PUT', fieldsPayload).then(function (r2) {
					if (!r2.body.success) { showErrors(r2.body); return null; }
					return r2.body;
				});
			});
		} else {
			chain = api(url('apiFormUpdate', f.id), 'PUT', payload).then(function (res) {
				if (!res.body.success) { showErrors(res.body); return null; }
				return api(url('apiFormFields', f.id), 'PUT', fieldsPayload).then(function (r2) {
					if (!r2.body.success) { showErrors(r2.body); return null; }
					return r2.body;
				});
			});
		}
		chain.then(function (res) {
			if (res !== null) {
				notify(t('Form saved.', 'Formular gespeichert.'));
				var dlg = document.getElementById('dfc-form-dialog');
				if (dlg && dlg.open) { dlg.close(); }
				load();
			}
		});
	}

	function togglePublish() {
		var f = state.current;
		var action = f.published ? 'apiFormUnpublish' : 'apiFormPublish';
		api(url(action, f.id), 'POST', {}).then(function (res) {
			if (res.body.success) {
				notify(f.published ? t('Form unpublished.', 'Formular zurückgenommen.') : t('Form published.', 'Formular veröffentlicht.'));
				var dlg = document.getElementById('dfc-form-dialog');
				if (dlg && dlg.open) { dlg.close(); }
				load();
			} else {
				showErrors(res.body);
			}
		});
	}

	function toggleEnabled() {
		var f = state.current;
		api(url('apiFormEnabled', f.id), 'POST', { enabled: !f.enabled }).then(function (res) {
			if (res.body.success) {
				notify(f.enabled ? t('Form disabled.', 'Formular deaktiviert.') : t('Form enabled.', 'Formular aktiviert.'));
				var dlg = document.getElementById('dfc-form-dialog');
				if (dlg && dlg.open) { dlg.close(); }
				load();
			} else {
				showErrors(res.body);
			}
		});
	}

	var editorDlg = document.getElementById('dfc-form-dialog');
	if (editorDlg) {
		// NC's notifications app preventDefault()s the global Escape keydown,
		// which suppresses the native <dialog> `cancel` event — wire an
		// explicit Escape keydown close.
		editorDlg.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				e.stopPropagation();
				if (editorDlg.open) { editorDlg.close(); }
			}
		});
	}
	var newBtn = document.getElementById('dfc-new-form');
	if (newBtn) { newBtn.addEventListener('click', function () { openEditor(null); }); }
	var cancelBtn = document.getElementById('dfc-editor-cancel');
	if (cancelBtn) {
		cancelBtn.addEventListener('click', function () {
			var dlg = document.getElementById('dfc-form-dialog');
			if (dlg && dlg.open) { dlg.close(); }
		});
	}
	var saveBtn = document.getElementById('dfc-editor-save');
	if (saveBtn) { saveBtn.addEventListener('click', saveEditor); }

	load();
})();
