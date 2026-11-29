/**
 * DefectCheck admin — per-form report list (read-only).
 * Table earns its place on desktop; on narrow screens it collapses to
 * `dfc-table--cards` with `data-cell` labels — never a scroll trap
 * (design-system table rule + product spec).
 */
(function () {
	'use strict';

	var app = document.getElementById('app-content');
	if (!app) { return; }
	var urls = {};
	try { urls = JSON.parse(app.getAttribute('data-dfc-urls') || '{}'); } catch (e) { urls = {}; }
	var DFC = window.DFC || {};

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

	var select = document.getElementById('dfc-report-form');
	var list = document.getElementById('dfc-reports-list');
	if (!select || !list) { return; }

	api(urls.apiForms, 'GET').then(function (res) {
		var forms = (res.body && res.body.forms) || [];
		if (forms.length === 0) {
			list.innerHTML = '<p class="dfc-empty">' + esc(t('No forms yet.')) + '</p>';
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
		list.innerHTML = '<p class="dfc-hint">' + esc(t('Loading…')) + '</p>';
		api((urls.apiFormReports || '').replace('__ID__', String(formId)), 'GET').then(function (res) {
			var reports = (res.body && res.body.reports) || [];
			if (reports.length === 0) {
				list.innerHTML = '<p class="dfc-empty">' + esc(t('No reports yet.')) + '</p>';
				return;
			}
			list.innerHTML = '<table class="dfc-table dfc-table--cards"><thead><tr>' +
				'<th>' + esc(t('Reference')) + '</th>' +
				'<th>' + esc(t('Ticket')) + '</th>' +
				'<th>' + esc(t('Files')) + '</th>' +
				'<th>' + esc(t('Tracking')) + '</th>' +
				'<th>' + esc(t('Received')) + '</th>' +
				'</tr></thead><tbody>' +
				reports.map(function (r) {
					return '<tr><td data-cell="' + esc(t('Reference')) + '"><code>' + esc(r.referenceCode) + '</code></td>' +
						'<td data-cell="' + esc(t('Ticket')) + '">' + (r.ticketNumber ? esc(r.ticketNumber) : (r.ticketId ? '#' + r.ticketId : '—')) + '</td>' +
						'<td data-cell="' + esc(t('Files')) + '">' + (r.attachmentCount || 0) + '</td>' +
						'<td data-cell="' + esc(t('Tracking')) + '">' + (r.trackingOptIn ? esc(t('Yes')) : esc(t('No'))) + '</td>' +
						'<td data-cell="' + esc(t('Received')) + '">' + esc(new Date(r.createdAt * 1000).toLocaleString()) + '</td></tr>';
				}).join('') + '</tbody></table>';
		}).catch(function () {
			if (DFC.toast) { DFC.toast('error', t('Could not load reports.')); }
			list.innerHTML = '<p class="dfc-error">' + esc(t('Could not load reports.')) + '</p>';
		});
	}
})();
