/**
 * DefectCheck admin — form list + builder on the admin REST API.
 * All mutation endpoints return {form}; the list + license state come
 * from GET /admin/forms. The editor runs on the kernel's DFC.openDialog
 * (shared chrome: head + close, focus trap/restore, dirty-close guard,
 * busy state) — no hand-rolled dialog.
 */
(function () {
	'use strict';

	var app = document.getElementById('app-content');
	if (!app) { return; }
	var urls = {};
	try { urls = JSON.parse(app.getAttribute('data-dfc-urls') || '{}'); } catch (e) { urls = {}; }

	var DFC = window.DFC || {};
	var state = { forms: [], license: null, presets: [], current: null, categories: [] };

	function t(text) {
		return typeof window.t === 'function' ? window.t('defectcheck', text) : text;
	}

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

	function notify(msg, kind) {
		if (DFC.toast) { DFC.toast(kind, msg); return; }
		var region = document.getElementById(kind === 'error' ? 'dfc-alert-region' : 'dfc-live-region');
		if (region) { region.textContent = msg; }
	}

	function esc(s) {
		var d = document.createElement('div');
		d.textContent = String(s);
		return d.innerHTML;
	}

	function showErrors(body) {
		if (body && body.fields && window.CheckFieldErrors) {
			window.CheckFieldErrors.markValidationFields(body.fields);
		}
		var msg = (body && body.message) || t('Could not save.');
		if (body && body.fields) {
			var parts = [];
			Object.keys(body.fields).forEach(function (k) { parts.push(k + ': ' + body.fields[k]); });
			msg = parts.join(' · ') || msg;
		}
		notify(msg, 'error');
	}

	function load() {
		api(urls.apiForms, 'GET').then(function (res) {
			if (!res.body.success) { notify(t('Could not load forms.'), 'error'); return; }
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
			list.innerHTML = '<p class="dfc-empty">' + esc(t('No forms yet — create one or start from a preset below.')) + '</p>';
		} else {
			list.innerHTML = state.forms.map(function (f) {
				var title = (f.title && (f.title.en || Object.values(f.title)[0])) || f.slug;
				var badges = [];
				if (f.published) {
					badges.push('<span class="dfc-badge dfc-badge--success">' + esc(t('Published')) + '</span>');
				} else {
					badges.push('<span class="dfc-badge dfc-badge--neutral">' + esc(t('Draft')) + '</span>');
				}
				if (!f.enabled) { badges.push('<span class="dfc-badge dfc-badge--warning">' + esc(t('Disabled')) + '</span>'); }
				return '<div class="dfc-list-row" data-form-id="' + f.id + '">' +
					'<div class="dfc-list-row__main"><strong>' + esc(title) + '</strong>' +
					'<span class="dfc-hint">' + esc(f.slug) + ' · ' + esc(t('%d reports').replace('%d', f.reportCount)) + '</span></div>' +
					'<div class="dfc-list-row__badges">' + badges.join('') + '</div>' +
					'<div class="dfc-list-row__actions">' +
					'<button type="button" class="dfc-btn dfc-btn--secondary" data-act="edit">' + esc(t('Edit')) + '</button>' +
					'<a class="dfc-btn dfc-btn--secondary" target="_blank" rel="noopener" href="' + esc((urls.publicForm || '').replace('__SLUG__', f.slug)) + '">' +
						esc(t('Open')) + '<span class="dfc-sr-only"> ' + esc(t('(opens in a new tab)')) + '</span></a>' +
					(f.published
						? '<a class="dfc-btn dfc-btn--secondary" target="_blank" rel="noopener" href="' + esc((urls.qrSheet || '').replace('__ID__', String(f.id))) + '">' +
							esc(t('Print QR')) + '<span class="dfc-sr-only"> ' + esc(t('(opens in a new tab)')) + '</span></a>'
						: '') +
					'<button type="button" class="dfc-btn dfc-btn--danger" data-act="delete">' + esc(t('Delete')) + '</button>' +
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
			var iconFor = function (name) {
				var tpl = document.querySelector('template[data-dfc-icon="' + name + '"]');
				return tpl ? tpl.innerHTML : '';
			};
			cards.innerHTML = state.presets.map(function (p) {
				return '<button type="button" class="dfc-card dfc-card--preset" data-preset="' + esc(p.id) + '">' +
					'<span class="dfc-card--preset__icon" aria-hidden="true">' + iconFor(p.icon) + '</span>' +
					'<span class="dfc-card--preset__body"><span class="dfc-card--preset__title">' + esc(p.label) + '</span>' +
					'<span class="dfc-card--preset__hint">' + esc(p.description) + '</span></span>' +
					'<span class="dfc-card--preset__cta">' + esc(t('Use preset')) + ' &rarr;</span></button>';
			}).join('');
			cards.querySelectorAll('[data-preset]').forEach(function (btn) {
				btn.addEventListener('click', function () { importPreset(btn.dataset.preset); });
			});
		}
	}

	function confirmDeleteForm(id, title, reportCount) {
		var message = reportCount > 0
			? t('Delete the form “%s”? Its %d existing reports are kept but lose their form link — they will show as orphaned.')
				.replace('%s', title).replace('%d', reportCount)
			: t('Delete the form “%s”?').replace('%s', title);
		var go = DFC.confirmDialog
			? DFC.confirmDialog(t('Delete form'), message, { confirmLabel: t('Delete'), danger: true })
			: Promise.resolve(false);
		go.then(function (ok) {
			if (!ok) { return; }
			api(url('apiFormDelete', id), 'DELETE').then(function (res) {
				if (res.body.success) {
					notify(t('Form deleted.'), 'success');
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
					notify(t('Preset imported — edit it to adjust texts and fields.'), 'success');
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

	function fieldTypeLabel(ty) {
		return {
			text: t('Text'), textarea: t('Long text'), number: t('Number'), date: t('Date'),
			select: t('Dropdown'), radio: t('Single choice'), checkbox: t('Checkbox'),
			email: t('Email'), phone: t('Phone'), multiselect: t('Multiple choice'),
			photo: t('Photo'), location: t('Location')
		}[ty] || ty;
	}

	function priorityLabel(p) {
		return { low: t('Low'), normal: t('Normal'), high: t('High') }[p] || p;
	}

	function openEditor(id) {
		var done = function (form) {
			state.current = form || { slug: '', title: { en: '', de: '' }, fields: [], published: false, enabled: true, contactAllowed: true, attachmentsAllowed: true, locationAllowed: false, defaultPriority: 'normal', categoryId: 0 };
			openEditorDialog(!form);
		};
		if (id === null) { done(null); return; }
		api(url('apiFormItem', id), 'GET').then(function (res) {
			if (res.body.success && res.body.form) { done(res.body.form); }
			else { notify(t('Could not load the form.'), 'error'); }
		});
	}

	function editorBodyHtml() {
		var f = state.current;
		var catOptions = '<option value="0">' + esc(t('Default category')) + '</option>' +
			state.categories.map(function (c) { return '<option value="' + esc(c.key) + '"' + '>' + esc(c.label) + '</option>'; }).join('');

		var fieldsHtml = (f.fields || []).map(function (field, i) {
			return '<fieldset class="dfc-editor-field" data-idx="' + i + '">' +
				'<legend>' + esc(t('Field %d').replace('%d', i + 1)) + '</legend>' +
				'<div class="dfc-grid">' +
				'<label>' + esc(t('Key')) + '<input type="text" data-f="key" value="' + esc(field.key || '') + '" required pattern="[a-z][a-z0-9_]*"></label>' +
				'<label>' + esc(t('Type')) + '<select data-f="type">' + FIELD_TYPES.map(function (ty) {
					var dis = ADVANCED[ty] && state.license && !state.license.licensed;
					return '<option value="' + ty + '"' + (field.type === ty ? ' selected' : '') + (dis ? ' disabled' : '') + '>' + esc(fieldTypeLabel(ty)) + (dis ? ' (DFC2)' : '') + '</option>';
				}).join('') + '</select></label>' +
				'<label>' + esc(t('Label (EN)')) + '<input type="text" data-f="label-en" value="' + esc((field.label && field.label.en) || '') + '" required></label>' +
				'<label>' + esc(t('Label (DE)')) + '<input type="text" data-f="label-de" value="' + esc((field.label && field.label.de) || '') + '"></label>' +
				'<label>' + esc(t('Options (EN, comma-separated)')) + '<input type="text" data-f="options-en" value="' + esc(((field.options && field.options.en) || []).join(', ')) + '"></label>' +
				'<label>' + esc(t('Options (DE)')) + '<input type="text" data-f="options-de" value="' + esc(((field.options && field.options.de) || []).join(', ')) + '"></label>' +
				'<label class="dfc-inline"><input type="checkbox" data-f="required"' + (field.required ? ' checked' : '') + '> ' + esc(t('Required')) + '</label>' +
				'<button type="button" class="dfc-btn dfc-btn--secondary" data-act="remove-field">' + esc(t('Remove')) + '</button>' +
				'</div></fieldset>';
		}).join('');

		return '<div class="dfc-grid">' +
			'<label>' + esc(t('Slug (public URL)')) + '<input type="text" id="dfc-ed-slug" value="' + esc(f.slug || '') + '" required' + (f.published ? ' disabled' : '') + '></label>' +
			'<label>' + esc(t('Title (EN)')) + '<input type="text" id="dfc-ed-title-en" value="' + esc((f.title && f.title.en) || '') + '" required></label>' +
			'<label>' + esc(t('Title (DE)')) + '<input type="text" id="dfc-ed-title-de" value="' + esc((f.title && f.title.de) || '') + '"></label>' +
			'<label>' + esc(t('Privacy note (EN)')) + '<input type="text" id="dfc-ed-privacy-en" value="' + esc((f.privacy && f.privacy.en) || '') + '"></label>' +
			'<label>' + esc(t('Privacy note (DE)')) + '<input type="text" id="dfc-ed-privacy-de" value="' + esc((f.privacy && f.privacy.de) || '') + '"></label>' +
			'<p class="dfc-editor-hint">' + esc(t('Shown to reporters on the public form — for example how you handle their data.')) + '</p>' +
			'<label>' + esc(t('Category')) + '<select id="dfc-ed-category">' + catOptions + '</select></label>' +
			'<label>' + esc(t('Priority')) + '<select id="dfc-ed-priority">' +
				['low', 'normal', 'high'].map(function (p) { return '<option value="' + p + '"' + (f.defaultPriority === p ? ' selected' : '') + '>' + esc(priorityLabel(p)) + '</option>'; }).join('') + '</select></label>' +
			'<label class="dfc-inline"><input type="checkbox" id="dfc-ed-contact"' + (f.contactAllowed ? ' checked' : '') + '> ' + esc(t('Allow contact opt-in')) + '</label>' +
			'<label class="dfc-inline"><input type="checkbox" id="dfc-ed-attach"' + (f.attachmentsAllowed ? ' checked' : '') + '> ' + esc(t('Allow attachments')) + '</label>' +
			'<label class="dfc-inline"><input type="checkbox" id="dfc-ed-location"' + (f.locationAllowed ? ' checked' : '') + '> ' + esc(t('Allow location')) + '</label>' +
			'</div>' +
			'<h4>' + esc(t('Fields')) + '</h4>' +
			'<div id="dfc-ed-fields">' + fieldsHtml + '</div>' +
			'<p><button type="button" class="dfc-btn dfc-btn--secondary" id="dfc-ed-add-field">' + esc(t('Add field')) + '</button></p>' +
			(f.id ? '<div class="dfc-dialog__actions dfc-dialog__actions--top">' +
				'<button type="button" class="dfc-btn dfc-btn--secondary" id="dfc-ed-publish">' + (f.published ? esc(t('Unpublish')) : esc(t('Publish'))) + '</button>' +
				'<button type="button" class="dfc-btn dfc-btn--secondary" id="dfc-ed-enabled">' + (f.enabled ? esc(t('Disable')) : esc(t('Enable'))) + '</button>' +
				'</div>' : '');
	}

	function readEditorIntoState(scope) {
		var f = state.current;
		f.slug = (scope.querySelector('#dfc-ed-slug') || {}).value || f.slug;
		f.title = {
			en: (scope.querySelector('#dfc-ed-title-en') || {}).value || '',
			de: (scope.querySelector('#dfc-ed-title-de') || {}).value || ''
		};
		var privacy = { en: (scope.querySelector('#dfc-ed-privacy-en') || {}).value || '' };
		var privacyDe = (scope.querySelector('#dfc-ed-privacy-de') || {}).value || '';
		if (privacyDe !== '') { privacy.de = privacyDe; }
		f.privacy = privacy;
		f.contactAllowed = !!(scope.querySelector('#dfc-ed-contact') || {}).checked;
		f.attachmentsAllowed = !!(scope.querySelector('#dfc-ed-attach') || {}).checked;
		f.locationAllowed = !!(scope.querySelector('#dfc-ed-location') || {}).checked;
		f.defaultPriority = (scope.querySelector('#dfc-ed-priority') || {}).value || 'normal';
		var catSel = scope.querySelector('#dfc-ed-category');
		f.categoryId = catSel ? parseInt(catSel.value, 10) || 0 : 0;
		f.fields = Array.prototype.map.call(scope.querySelectorAll('.dfc-editor-field'), function (fs) {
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

	function openEditorDialog(isNew) {
		if (!DFC.openDialog) { return; }
		var body = document.createElement('div');
		body.innerHTML = editorBodyHtml();
		var apiHandle = DFC.openDialog({
			title: isNew ? t('New form') : t('Edit form'),
			body: body,
			wide: true,
			submitLabel: t('Save'),
			onSubmit: function (formData, dialogApi, formEl) {
				return saveEditor(formEl);
			},
			onOpen: function (handle) {
				// Stable ids for e2e + AT wiring on kernel-rendered chrome.
				handle.dialog.id = 'dfc-form-dialog';
				var foot = handle.dialog.querySelector('.dfc-dialog__form > .dfc-dialog__actions');
				var cancel = foot && foot.querySelector('.dfc-btn--secondary');
				var save = foot && foot.querySelector('.dfc-btn--primary');
				if (cancel) { cancel.id = 'dfc-editor-cancel'; }
				if (save) { save.id = 'dfc-editor-save'; }
				wireEditorButtons(handle);
			}
		});
		state.editorApi = apiHandle;
	}

	function wireEditorButtons(handle) {
		var scope = handle.body;
		var rerender = function () {
			readEditorIntoState(scope);
			scope.innerHTML = editorBodyHtml();
			wireEditorButtons(handle);
		};
		var addBtn = scope.querySelector('#dfc-ed-add-field');
		if (addBtn) {
			addBtn.addEventListener('click', function () {
				readEditorIntoState(scope);
				state.current.fields.push({ key: 'field_' + (state.current.fields.length + 1), type: 'text', label: { en: '', de: '' }, required: false });
				scope.innerHTML = editorBodyHtml();
				wireEditorButtons(handle);
			});
		}
		scope.querySelectorAll('[data-act="remove-field"]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				readEditorIntoState(scope);
				state.current.fields.splice(parseInt(btn.closest('.dfc-editor-field').dataset.idx, 10), 1);
				scope.innerHTML = editorBodyHtml();
				wireEditorButtons(handle);
			});
		});
		var pub = scope.querySelector('#dfc-ed-publish');
		if (pub) { pub.addEventListener('click', togglePublish); }
		var en = scope.querySelector('#dfc-ed-enabled');
		if (en) { en.addEventListener('click', toggleEnabled); }
	}

	function saveEditor(scope) {
		readEditorIntoState(scope);
		var f = state.current;
		var isNew = !f.id;
		var payload = {
			slug: f.slug,
			title: f.title,
			privacy: f.privacy,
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
				if (!res.body.success) { showErrors(res.body); return false; }
				var id = res.body.form.id;
				return api(url('apiFormFields', id), 'PUT', fieldsPayload).then(function (r2) {
					if (!r2.body.success) { showErrors(r2.body); return false; }
					return true;
				});
			});
		} else {
			chain = api(url('apiFormUpdate', f.id), 'PUT', payload).then(function (res) {
				if (!res.body.success) { showErrors(res.body); return false; }
				return api(url('apiFormFields', f.id), 'PUT', fieldsPayload).then(function (r2) {
					if (!r2.body.success) { showErrors(r2.body); return false; }
					return true;
				});
			});
		}
		return chain.then(function (okFlag) {
			if (okFlag) { notify(t('Form saved.'), 'success'); load(); }
			return okFlag;
		});
	}

	function togglePublish() {
		var f = state.current;
		var action = f.published ? 'apiFormUnpublish' : 'apiFormPublish';
		api(url(action, f.id), 'POST', {}).then(function (res) {
			if (res.body.success) {
				notify(f.published ? t('Form unpublished.') : t('Form published.'), 'success');
				if (state.editorApi) { state.editorApi.close(); }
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
				notify(f.enabled ? t('Form disabled.') : t('Form enabled.'), 'success');
				if (state.editorApi) { state.editorApi.close(); }
				load();
			} else {
				showErrors(res.body);
			}
		});
	}

	var newBtn = document.getElementById('dfc-new-form');
	if (newBtn) { newBtn.addEventListener('click', function () { openEditor(null); }); }

	load();
})();
