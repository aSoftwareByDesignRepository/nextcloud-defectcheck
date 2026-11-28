/**
 * DefectCheck settings pages — loads getSettings once, renders per-section
 * controls, saves via the settings or license endpoint.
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
	var body = document.getElementById('dfc-settings-body');
	var saveBtn = document.getElementById('dfc-settings-save');
	var status = document.getElementById('dfc-settings-status');

	function t(text) {
		return typeof window.t === 'function' ? window.t('defectcheck', text) : text;
	}
	function esc(s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

	function api(path, method, payload) {
		return fetch(path, {
			method: method,
			headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'requesttoken': (OC && OC.requestToken) || '' },
			credentials: 'same-origin',
			body: payload !== undefined ? JSON.stringify(payload) : undefined
		}).then(function (r) { return r.json().catch(function () { return {}; }).then(function (b) { return { status: r.status, body: b }; }); });
	}

	var settings = null, license = null;

	function field(name, label, input) {
		return '<div class="dfc-field"><label for="' + esc(name) + '">' + esc(label) + '</label>' + input + '<p class="dfc-field-error" id="err-' + esc(name) + '" role="alert" hidden></p></div>';
	}
	function num(name, val, min) {
		return '<input type="number" id="' + esc(name) + '" value="' + esc(String(val)) + '" min="' + esc(String(min || 1)) + '">';
	}
	function txt(name, val, ph) {
		return '<input type="text" id="' + esc(name) + '" value="' + esc(val || '') + '"' + (ph ? ' placeholder="' + esc(ph) + '"' : '') + '>';
	}
	function chk(name, label, on) {
		return '<label class="dfc-inline"><input type="checkbox" id="' + esc(name) + '"' + (on ? ' checked' : '') + '> ' + esc(label) + '</label>';
	}

	function render() {
		var html = '';
		if (section === 'access') {
			html = '<fieldset><legend>' + esc(t('Access mode')) + '</legend>' +
				'<label class="dfc-choice"><input type="radio" name="accessMode" value="open"' + (settings.accessMode !== 'restricted' ? ' checked' : '') + '> <span>' + esc(t('Open — every signed-in user')) + '</span></label>' +
				'<label class="dfc-choice"><input type="radio" name="accessMode" value="restricted"' + (settings.accessMode === 'restricted' ? ' checked' : '') + '> <span>' + esc(t('Restricted — allowlist below')) + '</span></label></fieldset>' +
				field('dfc-access-groups', t('Allowed groups (one group id per line)'), '<textarea id="dfc-access-groups" rows="3">' + esc((settings.accessGroups || []).join('\n')) + '</textarea>') +
				field('dfc-access-users', t('Allowed users (one user id per line)'), '<textarea id="dfc-access-users" rows="3">' + esc((settings.accessUsers || []).join('\n')) + '</textarea>') +
				field('dfc-app-admins', t('App admins (one user id per line)'), '<textarea id="dfc-app-admins" rows="3">' + esc((settings.appAdmins || []).join('\n')) + '</textarea>');
		} else if (section === 'spam') {
			html = field('dfc-submit-limit', t('Submissions per IP per hour'), num('dfc-submit-limit', settings.submitPerIpHour)) +
				field('dfc-upload-limit', t('Uploads per IP per hour'), num('dfc-upload-limit', settings.uploadPerIpHour)) +
				field('dfc-upload-mb', t('Max upload size (MB)'), num('dfc-upload-mb', settings.uploadMaxMb)) +
				field('dfc-form-limit', t('Form reads per IP per hour'), num('dfc-form-limit', settings.formPerIpHour)) +
				field('dfc-honeypot', t('Honeypot field name'), txt('dfc-honeypot', settings.honeypotField, 'dfc_website')) +
				field('dfc-retention', t('Abuse log retention (days)'), num('dfc-retention', settings.abuseLogDays));
		} else if (section === 'license') {
			var st = license.licensed ? '<p class="dfc-success">' + esc(t('License active — up to %d forms and %d embeds. Valid until %s.').replace('%d', license.maxForms).replace('%d', license.maxEmbeds).replace('%s', license.validUntil || '—')) + '</p>' :
				(license.expired ? '<p class="dfc-error">' + esc(t('Your license has expired.')) + '</p>' :
				'<p class="dfc-hint">' + esc(t('Free plan: 1 published form. Paste a DFC2 key to unlock more.')) + '</p>');
			html = st +
				field('dfc-license-key', t('DFC2 license key'), '<textarea id="dfc-license-key" rows="4" placeholder="DFC2.…"></textarea>') +
				(license.licensed ? '<button type="button" class="dfc-btn dfc-btn--secondary" id="dfc-license-remove">' + esc(t('Remove license')) + '</button>' : '');
		}
		body.innerHTML = html;

		var rm = document.getElementById('dfc-license-remove');
		if (rm) {
			rm.addEventListener('click', function () {
				api(urls.apiLicenseDelete, 'DELETE').then(function (res) {
					if (res.body.success) { license = res.body.license; render(); status.textContent = t('License removed.'); }
				});
			});
		}
	}

	function lines(id) {
		return (document.getElementById(id).value || '').split('\n').map(function (s) { return s.trim(); }).filter(Boolean);
	}

	saveBtn.addEventListener('click', function () {
		status.textContent = '';
		if (section === 'license') {
			var key = (document.getElementById('dfc-license-key').value || '').trim();
			if (key === '') { status.textContent = t('Paste a key first.'); return; }
			api(urls.apiLicense, 'POST', { license: key }).then(function (res) {
				if (res.body.success) {
					license = res.body.license;
					render();
					status.textContent = t('License applied.');
				} else {
					var err = document.getElementById('err-dfc-license-key');
					var msg = (res.body.fields && res.body.fields.license) || res.body.message || t('Invalid key.');
					if (err) { err.textContent = msg; err.hidden = false; }
					status.textContent = msg;
				}
			});
			return;
		}
		var payload = {};
		if (section === 'access') {
			var mode = document.querySelector('input[name="accessMode"]:checked');
			payload = {
				accessMode: mode ? mode.value : 'open',
				accessGroups: lines('dfc-access-groups'),
				accessUsers: lines('dfc-access-users'),
				appAdmins: lines('dfc-app-admins')
			};
		} else if (section === 'spam') {
			payload = {
				submitPerIpHour: parseInt(document.getElementById('dfc-submit-limit').value, 10) || 10,
				uploadPerIpHour: parseInt(document.getElementById('dfc-upload-limit').value, 10) || 30,
				uploadMaxMb: parseInt(document.getElementById('dfc-upload-mb').value, 10) || 10,
				formPerIpHour: parseInt(document.getElementById('dfc-form-limit').value, 10) || 120,
				honeypotField: (document.getElementById('dfc-honeypot').value || '').trim(),
				abuseLogDays: parseInt(document.getElementById('dfc-retention').value, 10) || 90
			};
		}
		api(urls.apiSettings, 'POST', payload).then(function (res) {
			if (res.body.success) {
				settings = res.body.settings;
				status.textContent = t('Saved.');
			} else {
				status.textContent = res.body.message || t('Could not save.');
			}
		});
	});

	api(urls.apiSettings, 'GET').then(function (res) {
		if (res.body.success) {
			settings = res.body.settings;
			license = res.body.license;
			render();
		} else {
			body.innerHTML = '<p class="dfc-error">' + esc(t('Could not load settings.')) + '</p>';
		}
	});
})();
