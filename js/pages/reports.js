/**
 * DefectCheck admin — per-form report list (read-only).
 */
(function () {
	'use strict';

	var app = document.getElementById('app-content');
	if (!app) { return; }
	var urls = {};
	try { urls = JSON.parse(app.getAttribute('data-dfc-urls') || '{}'); } catch (e) { urls = {}; }

	function t(en, de) { return (document.documentElement.lang || 'en').slice(0, 2) === 'de' ? de : en; }
	function esc(s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

	function api(path, method, payload) {
		return fetch(path, {
			method: method,
			headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'requesttoken': (OC && OC.requestToken) || '' },
			credentials: 'same-origin',
			body: payload !== undefined ? JSON.stringify(payload) : undefined
		}).then(function (r) { return r.json().catch(function () { return {}; }).then(function (b) { return { status: r.status, body: b }; }); });
	}

	var select = document.getElementById('dfc-report-form');
	var list = document.getElementById('dfc-reports-list');
	if (!select || !list) { return; }

	api(urls.apiForms, 'GET').then(function (res) {
		var forms = (res.body && res.body.forms) || [];
		if (forms.length === 0) {
			list.innerHTML = '<p class="dfc-hint">' + esc(t('No forms yet.', 'Noch keine Formulare.')) + '</p>';
			select.disabled = true;
			return;
		}
		select.innerHTML = forms.map(function (f) {
			var title = (f.title && (f.title.en || Object.values(f.title)[0])) || f.slug;
			return '<option value="' + f.id + '">' + esc(title) + ' (' + esc(f.slug) + ')</option>';
		}).join('');
		loadReports(forms[0].id);
	});

	select.addEventListener('change', function () { loadReports(parseInt(select.value, 10)); });

	function loadReports(formId) {
		list.innerHTML = '<p class="dfc-hint">' + esc(t('Loading…', 'Laden…')) + '</p>';
		api((urls.apiFormReports || '').replace('__ID__', String(formId)), 'GET').then(function (res) {
			var reports = (res.body && res.body.reports) || [];
			if (reports.length === 0) {
				list.innerHTML = '<p class="dfc-hint">' + esc(t('No reports yet.', 'Noch keine Meldungen.')) + '</p>';
				return;
			}
			list.innerHTML = '<table class="dfc-table"><thead><tr>' +
				'<th>' + esc(t('Reference', 'Referenz')) + '</th>' +
				'<th>' + esc(t('Ticket', 'Ticket')) + '</th>' +
				'<th>' + esc(t('Files', 'Dateien')) + '</th>' +
				'<th>' + esc(t('Tracking', 'Verfolgung')) + '</th>' +
				'<th>' + esc(t('Received', 'Eingegangen')) + '</th>' +
				'</tr></thead><tbody>' +
				reports.map(function (r) {
					return '<tr><td><code>' + esc(r.referenceCode) + '</code></td>' +
						'<td>' + (r.ticketNumber ? esc(r.ticketNumber) : (r.ticketId ? '#' + r.ticketId : '—')) + '</td>' +
						'<td>' + (r.attachmentCount || 0) + '</td>' +
						'<td>' + (r.trackingOptIn ? esc(t('Yes', 'Ja')) : esc(t('No', 'Nein'))) + '</td>' +
						'<td>' + esc(new Date(r.createdAt * 1000).toLocaleString()) + '</td></tr>';
				}).join('') + '</tbody></table>';
		});
	}
})();
