/**
 * DefectCheck admin — per-form report list + spatial overview (geo-map
 * consolidation spec 2026-12).
 *
 * One shared filter state {q, category, unlinked} drives BOTH the list
 * (server-side before the row cap) and the overview map (geo endpoint
 * takes the same params — they can never diverge). Table earns its place
 * on desktop; on narrow screens it collapses to `dfc-table--cards` with
 * `data-cell` labels — never a scroll trap.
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
	function dateTimeCell(epochSeconds) {
		var d = new Date(epochSeconds * 1000);
		return '<span class="dfc-report-datetime"><span class="dfc-report-date">' + esc(d.toLocaleDateString()) + '</span> <span class="dfc-report-time">' + esc(d.toLocaleTimeString()) + '</span></span>';
	}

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
	var overviewPanel = document.getElementById('dfc-reports-overview');
	var overviewBody = document.getElementById('dfc-reports-overview-body');
	var overviewToggle = document.getElementById('dfc-overview-toggle');
	var mapHost = document.getElementById('dfc-reports-map');
	var mapEmpty = document.getElementById('dfc-reports-map-empty');
	var capNote = document.getElementById('dfc-reports-cap-note');
	var legendHost = document.getElementById('dfc-reports-legend');
	var statsHost = document.getElementById('dfc-reports-stats');
	var searchInput = document.getElementById('dfc-report-search');
	var pillsHost = document.getElementById('dfc-report-pills');
	if (!select || !list) { return; }

	var mapConfig = {};
	try { mapConfig = JSON.parse((overviewPanel && overviewPanel.getAttribute('data-dfc-map')) || '{}'); } catch (e) { mapConfig = {}; }

	// Shared filter state — pills + search drive list AND map together.
	// ORPHANED selects the "reports whose form was deleted" bucket promised
	// by the delete-form confirm; it is not a numeric form id.
	var ORPHANED = 'orphaned';
	var state = { formId: 0, q: '', category: null, unlinked: false };
	var geoLegend = null;       // {fieldKey, options:{wire:{locale:label}}}
	var geoUnlinkedMeaningful = false;
	var overview = null;        // mounted overview controller
	var pendingExpandId = 0;    // row to auto-expand after next list render
	var listSeq = 0;
	var geoSeq = 0;
	var searchTimer = null;

	var reducedMotion = typeof window.matchMedia === 'function'
		&& window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	/* ---------- boot + ?ref= deep link ---------- */

	var deepLinkRef = null;
	try { deepLinkRef = new URLSearchParams(window.location.search).get('ref'); } catch (e) { deepLinkRef = null; }

	api(urls.apiForms, 'GET').then(function (res) {
		var forms = (res.body && res.body.forms) || [];
		select.innerHTML = forms.map(function (f) {
			var title = (f.title && (f.title.en || Object.values(f.title)[0])) || f.slug;
			return '<option value="' + f.id + '">' + esc(title) + ' (' + esc(f.slug) + ')</option>';
		}).join('') +
			'<option value="' + ORPHANED + '">' + esc(t('Orphaned reports')) + '</option>';
		var first = forms.length ? forms[0].id : ORPHANED;
		if (deepLinkRef) {
			resolveDeepLink(deepLinkRef, first);
		} else {
			loadForm(first);
		}
	});

	select.addEventListener('change', function () {
		state.q = '';
		state.category = null;
		state.unlinked = false;
		if (searchInput) { searchInput.value = ''; }
		loadForm(select.value);
	});

	/**
	 * ?ref= lands on whatever form was selected first — resolve the ref
	 * across forms via by-ref so the correct form is selected and the row
	 * expands even when it is outside the loaded list page (MH-05b).
	 */
	function resolveDeepLink(ref, fallbackFormId) {
		var u = (urls.apiReportByRef || '').replace('__REF__', encodeURIComponent(ref));
		api(u, 'GET').then(function (res) {
			var hit = res.body || {};
			if (res.status === 200 && hit.formId && hit.reportId) {
				// A resolved ref whose form was deleted routes to the
				// orphan bucket instead of the (404) form reports URL —
				// by-ref stays identical for live forms (no oracle).
				var live = [].some.call(select.options, function (o) {
					return o.value !== ORPHANED && parseInt(o.value, 10) === hit.formId;
				});
				var target = live ? String(hit.formId) : ORPHANED;
				select.value = target;
				state.q = String(ref);
				if (searchInput) { searchInput.value = String(ref); }
				pendingExpandId = hit.reportId;
				loadForm(target);
				return;
			}
			if (DFC.toast) { DFC.toast('error', t('Report not found.')); }
			loadForm(fallbackFormId);
		}).catch(function () {
			loadForm(fallbackFormId);
		});
	}

	/* ---------- shared state → parallel refresh ---------- */

	function loadForm(sel) {
		state.formId = sel === ORPHANED ? ORPHANED : parseInt(sel, 10);
		if (state.formId === ORPHANED) {
			// The bucket renders no pills — a stale hidden category/unlinked
			// filter would narrow the list with no visible way to clear it.
			state.category = null;
			state.unlinked = false;
		}
		list.innerHTML = '<p class="dfc-hint">' + esc(t('Loading…')) + '</p>';
		fetchGeo();
		fetchList();
	}

	function geoQuery() {
		var params = [];
		// AC-L: q composes on BOTH endpoints — the map must follow the
		// same shared filter state as the list (spec: map ≠ list can
		// never diverge, even on >PIN_CAP forms).
		if (state.q !== '') { params.push('q=' + encodeURIComponent(state.q)); }
		if (state.category) { params.push('category=' + encodeURIComponent(state.category)); }
		if (state.unlinked) { params.push('unlinked=1'); }
		return params.length ? '?' + params.join('&') : '';
	}

	function listQuery() {
		var params = [];
		if (state.q !== '') { params.push('q=' + encodeURIComponent(state.q)); }
		if (state.category) { params.push('category=' + encodeURIComponent(state.category)); }
		if (state.unlinked) { params.push('unlinked=1'); }
		params.push('limit=200');
		return '?' + params.join('&');
	}

	/* ---------- overview: stats strip + map + legend ---------- */

	function fetchGeo() {
		var seq = ++geoSeq;
		var formId = state.formId;
		// Orphan bucket has no form → no field layout → no pins/stats to
		// consolidate; the overview panel stays hidden for it.
		if (formId === ORPHANED) { hideOverview(); return; }
		api((urls.apiFormReportsGeo || '').replace('__ID__', String(formId)) + geoQuery(), 'GET').then(function (res) {
			if (seq !== geoSeq || formId !== state.formId) { return; }
			var geo = res.body || {};
			if (res.status !== 200 || !geo.stats) {
				hideOverview();
				return;
			}
			renderStats(geo.stats);
			geoLegend = geo.legend || null;
			geoUnlinkedMeaningful = geo.stats.unlinked !== null && geo.stats.unlinked !== undefined;
			renderPills();
			renderLegend(geoLegend);
			renderMap(geo);
		}).catch(function () {
			if (seq === geoSeq) { hideOverview(); }
		});
	}

	function hideOverview() {
		if (overviewPanel) { overviewPanel.hidden = true; }
		destroyOverview();
		geoLegend = null;
		geoUnlinkedMeaningful = false;
		renderPills();
	}

	function renderStats(stats) {
		if (!statsHost) { return; }
		var tiles = [
			{ label: t('Total reports'), value: stats.total },
			{ label: t('Last 7 days'), value: stats.last7d },
			{ label: t('Last 30 days'), value: stats.last30d },
		];
		if (stats.unlinked !== null && stats.unlinked !== undefined) {
			tiles.push({ label: t('Without ticket'), value: stats.unlinked, warn: stats.unlinked > 0 });
		}
		tiles.push({ label: t('With attachments'), value: stats.withAttachments });
		statsHost.innerHTML = tiles.map(function (tile) {
			return '<div class="dfc-stat-tile' + (tile.warn ? ' dfc-stat-tile--warning' : '') + '">' +
				'<span class="dfc-stat-tile__label">' + esc(tile.label) + '</span>' +
				'<span class="dfc-stat-tile__value">' + esc(String(tile.value === null || tile.value === undefined ? 0 : tile.value)) + '</span>' +
				'</div>';
		}).join('');
	}

	function renderLegend(legend) {
		if (!legendHost) { return; }
		if (!legend || !legend.options || Object.keys(legend.options).length === 0) {
			legendHost.hidden = true;
			legendHost.innerHTML = '';
			return;
		}
		var GM = window.DFCGeoMap || {};
		legendHost.innerHTML = Object.keys(legend.options).map(function (wire) {
			var label = pickI18n(legend.options[wire]) || wire;
			var hue = typeof GM.pinHue === 'function' ? GM.pinHue(wire) : 210;
			return '<span class="dfc-legend__chip" role="listitem">' +
				'<span class="dfc-legend__dot" style="--dfc-pin-hue:' + hue + '" aria-hidden="true"></span>' +
				esc(label) + '</span>';
		}).join('');
		legendHost.hidden = false;
	}

	function renderMap(geo) {
		if (!overviewPanel || !mapHost) { return; }
		overviewPanel.hidden = false;
		var pins = Array.isArray(geo.pins) ? geo.pins : [];
		var hasLocated = (geo.locatedTotal || pins.length) > 0;

		if (capNote) {
			var capped = (geo.locatedTotal || 0) > pins.length;
			capNote.hidden = !capped;
			if (capped) {
				capNote.textContent = t('Showing {shown} of {total} located reports')
					.replace('{shown}', String(pins.length))
					.replace('{total}', String(geo.locatedTotal));
			}
		}
		if (mapEmpty) {
			mapEmpty.hidden = hasLocated;
			if (!hasLocated) { mapEmpty.textContent = t('No located reports yet.'); }
		}
		mapHost.hidden = !hasLocated;
		if (!hasLocated) {
			destroyOverview();
			return;
		}

		var expectedForm = state.formId;
		var GM = window.DFCGeoMap || {};
		var mount = function () {
			if (!overview) {
				overview = GM.mountOverview({
					host: mapHost,
					tileUrl: mapConfig.tileUrl,
					attribution: mapConfig.tileAttribution,
					centerLat: mapConfig.centerLat,
					centerLng: mapConfig.centerLng,
					zoom: mapConfig.zoom,
					unavailableText: t('Map could not load. Reports remain listed below.'),
					popupFor: buildPinPopup,
				});
			}
			overview.setPins(pins);
			if (!overviewBody || !overviewBody.hidden) { overview.invalidate(); }
		};
		if (GM.leafletReady && GM.leafletReady()) {
			mount();
		} else if (GM.loadLeaflet) {
			mapHost.textContent = '';
			GM.loadLeaflet().then(function (ok) {
				// Form switched while Leaflet loaded → these pins are stale.
				if (state.formId !== expectedForm) { return; }
				if (!ok) {
					mapHost.className = 'dfc-geo-map dfc-geo-map--unavailable';
					mapHost.setAttribute('role', 'status');
					mapHost.textContent = t('Map could not load. Reports remain listed below.');
					return;
				}
				mount();
			});
		}
	}

	function destroyOverview() {
		if (overview) { try { overview.destroy(); } catch (e) { /* ignore */ } overview = null; }
	}

	/* ---------- filter bar: pills + debounced search ---------- */

	function renderPills() {
		if (!pillsHost) { return; }
		var options = geoLegend && geoLegend.options ? Object.keys(geoLegend.options) : [];
		var showUnlinked = geoUnlinkedMeaningful;
		if (options.length === 0 && !showUnlinked) {
			pillsHost.hidden = true;
			pillsHost.innerHTML = '';
			return;
		}
		pillsHost.hidden = false;
		var html = '';
		var press = function (active) { return ' aria-pressed="' + (active ? 'true' : 'false') + '"'; };
		html += '<button type="button" class="dfc-filter" data-pill="all"' + press(state.category === null) + '>' + esc(t('All')) + '</button>';
		options.forEach(function (wire) {
			var label = pickI18n(geoLegend.options[wire]) || wire;
			html += '<button type="button" class="dfc-filter" data-pill-cat="' + esc(wire) + '"' + press(state.category === wire) + '>' + esc(label) + '</button>';
		});
		if (showUnlinked) {
			html += '<button type="button" class="dfc-filter" data-pill="unlinked"' + press(state.unlinked) + '>' + esc(t('No ticket linked')) + '</button>';
		}
		pillsHost.innerHTML = html;

		pillsHost.querySelectorAll('[data-pill-cat]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.category = btn.getAttribute('data-pill-cat');
				refreshFiltered();
			});
		});
		pillsHost.querySelectorAll('[data-pill="all"]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.category = null;
				refreshFiltered();
			});
		});
		pillsHost.querySelectorAll('[data-pill="unlinked"]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.unlinked = !state.unlinked;
				refreshFiltered();
			});
		});
	}

	function refreshFiltered() {
		renderPills();
		fetchGeo();
		fetchList();
	}

	if (searchInput) {
		searchInput.addEventListener('input', function () {
			if (searchTimer) { clearTimeout(searchTimer); }
			searchTimer = setTimeout(function () {
				state.q = searchInput.value.trim();
				fetchList();
				fetchGeo();
			}, 300);
		});
	}

	if (overviewToggle && overviewBody) {
		overviewToggle.addEventListener('click', function () {
			var collapsing = overviewToggle.getAttribute('aria-expanded') === 'true';
			overviewToggle.setAttribute('aria-expanded', collapsing ? 'false' : 'true');
			overviewToggle.textContent = collapsing ? t('Expand') : t('Collapse');
			overviewBody.hidden = collapsing;
			if (!collapsing && overview) {
				requestAnimationFrame(function () { overview.invalidate(); setTimeout(function () { overview.invalidate(); }, 60); });
			}
		});
	}

	/* ---------- pin popups ---------- */

	function buildPinPopup(pin) {
		var wrap = document.createElement('div');
		wrap.className = 'dfc-pin-popup';
		var ref = document.createElement('span');
		ref.className = 'dfc-pin-popup__ref';
		ref.textContent = pin.referenceCode || '';
		wrap.appendChild(ref);
		var meta = document.createElement('span');
		meta.className = 'dfc-pin-popup__meta';
		var bits = [];
		if (pin.createdAt) {
			try { bits.push(new Date(pin.createdAt * 1000).toLocaleString()); } catch (e) { /* skip */ }
		}
		if (pin.category && geoLegend && geoLegend.options && geoLegend.options[pin.category]) {
			bits.push(pickI18n(geoLegend.options[pin.category]) || pin.category);
		} else if (pin.category) {
			bits.push(String(pin.category));
		}
		bits.push(pin.ticketLinked ? t('Ticket linked') : t('No ticket linked'));
		meta.textContent = bits.join(' · ');
		wrap.appendChild(meta);
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'dfc-pin-popup__link';
		btn.textContent = t('Open report');
		btn.addEventListener('click', function () { openReportByRef(pin.referenceCode, pin.id); });
		wrap.appendChild(btn);
		return wrap;
	}

	/**
	 * Popups + ticketcheck backlinks resolve through by-ref: the pin set
	 * (≤500) outlives the loaded list page (≤200), so expanding requires
	 * a filtered reload rather than a DOM lookup.
	 */
	function openReportByRef(ref, reportId) {
		var apply = function (formId, rid) {
			var live = [].some.call(select.options, function (o) {
				return o.value !== ORPHANED && parseInt(o.value, 10) === formId;
			});
			var target = live ? formId : ORPHANED;
			if (target !== state.formId) {
				select.value = String(target);
				state.formId = target;
			}
			state.q = String(ref || '');
			if (searchInput) { searchInput.value = state.q; }
			pendingExpandId = rid || 0;
			fetchList();
			fetchGeo();
		};
		if (reportId) {
			// Pin payloads carry the report id — skip the resolver; still
			// funnel through a filtered reload so the row is guaranteed
			// present beyond the loaded page.
			apply(state.formId, reportId);
			return;
		}
		var u = (urls.apiReportByRef || '').replace('__REF__', encodeURIComponent(String(ref || '')));
		api(u, 'GET').then(function (res) {
			var hit = res.body || {};
			if (res.status === 200 && hit.formId && hit.reportId) {
				apply(hit.formId, hit.reportId);
			}
		}).catch(function () { /* pin stays — user can still read the popup */ });
	}

	/* ---------- list ---------- */

	function fetchList() {
		var seq = ++listSeq;
		var formId = state.formId;
		var listUrl = formId === ORPHANED
			? (urls.apiReportsOrphaned || '')
			: (urls.apiFormReports || '').replace('__ID__', String(formId));
		api(listUrl + listQuery(), 'GET').then(function (res) {
			if (seq !== listSeq || formId !== state.formId) { return; }
			// Re-render drops every expanded row — destroy its map first so
			// Leaflet instances never leak detached containers.
			Object.keys(detailMaps).forEach(destroyDetailMap);
			var reports = (res.body && res.body.reports) || [];
			var totalMatching = (res.body && typeof res.body.totalMatching === 'number') ? res.body.totalMatching : reports.length;
			var filtered = state.q !== '' || state.category !== null || state.unlinked;
			if (reports.length === 0) {
				var emptyText = filtered ? t('No reports match.')
					: (formId === ORPHANED ? t('No orphaned reports.') : t('No reports yet.'));
				list.innerHTML = '<p class="dfc-empty">' + esc(emptyText) + '</p>';
				announce(emptyText);
				return;
			}
			announce(t('{n} reports').replace('{n}', String(totalMatching)));
			list.innerHTML = '<table class="dfc-table dfc-table--cards"><thead><tr>' +
				'<th>' + esc(t('Reference')) + '</th>' +
				'<th>' + esc(t('Category')) + '</th>' +
				'<th>' + esc(t('Summary')) + '</th>' +
				'<th>' + esc(t('Ticket')) + '</th>' +
				'<th>' + esc(t('Files')) + '</th>' +
				'<th>' + esc(t('Tracking')) + '</th>' +
				'<th>' + esc(t('Received')) + '</th>' +
				'<th><span class="dfc-sr-only">' + esc(t('Details')) + '</span></th>' +
				'</tr></thead><tbody>' +
				reports.map(function (r) {
					var ticketCell;
					if (r.ticketLinked || r.ticketId) {
						var label = r.ticketNumber ? r.ticketNumber : '#' + r.ticketId;
						ticketCell = urls.ticketShow
							? '<a href="' + esc(urls.ticketShow.replace('__ID__', String(r.ticketId))) + '" class="dfc-report-ticket" title="' + esc(t('Open in TicketCheck')) + '">' + esc(label) + '</a>'
							: esc(label);
					} else {
						ticketCell = urls.ticketShow ? esc(t('No ticket linked')) : '—';
					}
					var categoryLabel = '—';
					if (r.category && geoLegend && geoLegend.options && geoLegend.options[r.category]) {
						categoryLabel = esc(pickI18n(geoLegend.options[r.category]) || r.category);
					} else if (r.category) {
						categoryLabel = esc(String(r.category));
					}
					var orphanBadge = r.orphaned === true
						? ' <span class="dfc-badge dfc-badge--warning"><span class="dfc-badge__dot" aria-hidden="true"></span><span class="dfc-badge__label">' + esc(t('Orphaned')) + '</span></span>'
						: '';
					return '<tr data-report-id="' + r.id + '" tabindex="0"><td data-cell="' + esc(t('Reference')) + '"><code>' + esc(r.referenceCode) + '</code>' + orphanBadge + '</td>' +
						'<td data-cell="' + esc(t('Category')) + '">' + categoryLabel + '</td>' +
						'<td data-cell="' + esc(t('Summary')) + '">' + (r.summary ? esc(r.summary) : '—') + '</td>' +
						'<td data-cell="' + esc(t('Ticket')) + '">' + ticketCell + '</td>' +
						'<td data-cell="' + esc(t('Files')) + '">' + (r.attachmentCount || 0) + '</td>' +
						'<td data-cell="' + esc(t('Tracking')) + '">' + (r.trackingOptIn ? esc(t('Yes')) : esc(t('No'))) + '</td>' +
						'<td data-cell="' + esc(t('Received')) + '">' + dateTimeCell(r.createdAt) + '</td>' +
						'<td data-cell="' + esc(t('Details')) + '"><button type="button" class="dfc-btn dfc-btn--secondary dfc-btn--sm" data-report-view="' + r.id + '" aria-expanded="false">' + esc(t('View')) + '</button></td></tr>';
				}).join('') + '</tbody></table>' +
				(totalMatching > reports.length
					? '<p class="dfc-hint">' + esc(t('Showing {shown} of {total} matching reports').replace('{shown}', String(reports.length)).replace('{total}', String(totalMatching))) + '</p>'
					: '');

			list.querySelectorAll('[data-report-view]').forEach(function (btn) {
				btn.addEventListener('click', function () { toggleDetail(btn); });
			});
			// Focusing a row highlights its pin — the map equivalent of the
			// list position (spec: keyboard parity for pin popups).
			list.querySelectorAll('tr[data-report-id]').forEach(function (tr) {
				tr.addEventListener('focusin', function () {
					if (overview) { overview.openPinFor(parseInt(tr.getAttribute('data-report-id'), 10)); }
				});
			});

			if (pendingExpandId) {
				var target = list.querySelector('[data-report-view="' + pendingExpandId + '"]');
				pendingExpandId = 0;
				if (target) {
					toggleDetail(target);
					if (target.scrollIntoView && !reducedMotion) {
						target.scrollIntoView({ block: 'nearest' });
					}
				}
			}
		}).catch(function () {
			if (seq !== listSeq) { return; }
			if (DFC.toast) { DFC.toast('error', t('Could not load reports.')); }
			list.innerHTML = '<p class="dfc-error">' + esc(t('Could not load reports.')) + '</p>';
		});
	}

	function announce(text) {
		var region = document.getElementById('dfc-live-region');
		if (region) { region.textContent = text; }
	}

	/* ---------- answer rendering ---------- */

	// Preferred i18n locale: the admin's Nextcloud locale, then 'en', then
	// whatever the form defines first — mirrors LabelI18n::resolve and
	// AnswerValidator::optionsForLocale server-side.
	// The UI-l10n language, not the regional-format locale — lang=es +
	// locale=de would otherwise mix German labels into a Spanish UI
	// (2026-12-02).
	var uiLocale = ((window.OC && OC.getLanguage && OC.getLanguage()) || 'en').slice(0, 2).toLowerCase();
	function pickI18n(map) {
		if (!map || typeof map !== 'object') { return ''; }
		return map[uiLocale] || map.en || Object.values(map)[0] || '';
	}
	function optionLabel(options, value) {
		if (!options || typeof options !== 'object') { return String(value); }
		// Wire values live in the 'en' slot (first locale as fallback); the
		// display label is the same index in the preferred locale.
		var wire = options.en || Object.values(options)[0] || [];
		var labels = options[uiLocale] || options.en || Object.values(options)[0] || [];
		var idx = wire.indexOf(value);
		if (idx === -1) { return String(value); }
		return String(labels[idx] !== undefined ? labels[idx] : value);
	}
	function renderAnswer(field, value, attachments) {
		var type = field ? field.type : '';
		var options = field ? field.options : null;
		var empty = value === null || value === undefined || value === '' ||
			(Array.isArray(value) && value.length === 0);
		switch (type) {
			case 'location':
				if (value && typeof value === 'object' && isFinite(value.lat) && isFinite(value.lng)) {
					var lat = Number(value.lat).toFixed(6);
					var lng = Number(value.lng).toFixed(6);
					var url = 'https://www.openstreetmap.org/?mlat=' + lat + '&mlon=' + lng + '#map=18/' + lat + '/' + lng;
					return '<a href="' + esc(url) + '" target="_blank" rel="noopener noreferrer">' + esc(lat + ', ' + lng) +
						'<span class="dfc-sr-only"> ' + esc(t('(opens in a new tab)')) + '</span></a>';
				}
				return null;
			case 'photo':
				if (empty) { return null; }
				return value.map(function (tid) {
					var a = attachments[tid];
					return esc(a && a.name ? a.name : t('Attached file'));
				}).join(', ');
			case 'checkbox':
				return value === true || value === 'true' || value === 1 ? esc(t('Yes')) : esc(t('No'));
			case 'select':
			case 'radio':
				if (value === null || value === undefined || value === '') { return null; }
				return esc(optionLabel(options, value));
			case 'multiselect':
				if (empty) { return null; }
				return value.map(function (v) { return esc(optionLabel(options, v)); }).join(', ');
			case 'date':
				if (empty) { return null; }
				try {
					return esc(new Date(String(value) + 'T00:00:00').toLocaleDateString(undefined, {
						year: 'numeric', month: 'short', day: 'numeric'
					}));
				} catch (e) { return esc(String(value)); }
			case 'number':
				if (empty) { return null; }
				return esc(typeof value === 'number' ? value.toLocaleString() : String(value));
			case 'email':
				if (empty) { return null; }
				return '<a href="mailto:' + esc(String(value)) + '">' + esc(String(value)) + '</a>';
			case 'phone':
				if (empty) { return null; }
				return '<a href="tel:' + esc(String(value).replace(/[^+0-9]/g, '')) + '">' + esc(String(value)) + '</a>';
			default:
				if (empty) { return null; }
				// Last resort for unknown structured values — never the
				// common path, but keeps legacy data readable.
				if (typeof value === 'object') { return esc(JSON.stringify(value)); }
				return esc(String(value));
		}
	}

	/* ---------- detail expander + per-row map ---------- */

	var detailMaps = {};

	function destroyDetailMap(reportId) {
		if (detailMaps[reportId]) {
			try { detailMaps[reportId].destroy(); } catch (e) { /* ignore */ }
			delete detailMaps[reportId];
		}
	}

	/**
	 * First located answer in field order — same rule the server applies
	 * for pins (multiple location fields → first located wins).
	 */
	function firstLocation(fields, fieldOrder, answers) {
		var keys = fieldOrder.concat(Object.keys(answers));
		var seen = {};
		for (var i = 0; i < keys.length; i++) {
			var k = keys[i];
			if (seen[k]) { continue; }
			seen[k] = true;
			var f = fields[k];
			var v = answers[k];
			if (f && f.type === 'location' && v && typeof v === 'object' &&
				isFinite(v.lat) && isFinite(v.lng)) {
				return { lat: Number(v.lat), lng: Number(v.lng) };
			}
		}
		return null;
	}

	function mountDetailMap(tr, reportId, coords) {
		var td = tr.querySelector('td');
		if (!td) { return; }
		var host = document.createElement('div');
		host.className = 'dfc-report-detail__map';
		td.appendChild(host);
		var GM = window.DFCGeoMap || {};
		var mount = function () {
			var latTxt = coords.lat.toFixed(6);
			var lngTxt = coords.lng.toFixed(6);
			detailMaps[reportId] = GM.mountPinViewer({
				host: host,
				lat: coords.lat,
				lng: coords.lng,
				tileUrl: mapConfig.tileUrl,
				attribution: mapConfig.tileAttribution,
				zoom: mapConfig.zoom,
				ariaLabel: t('Report location map, coordinates {lat}, {lng}')
					.replace('{lat}', latTxt).replace('{lng}', lngTxt),
			});
			requestAnimationFrame(function () {
				if (detailMaps[reportId] && detailMaps[reportId].invalidate) { detailMaps[reportId].invalidate(); }
			});
		};
		if (GM.leafletReady && GM.leafletReady()) {
			mount();
		} else if (GM.loadLeaflet) {
			GM.loadLeaflet().then(function (ok) {
				if (!ok) {
					host.className = 'dfc-geo-map dfc-geo-map--unavailable';
					host.setAttribute('role', 'status');
					host.textContent = t('Map could not load — use the link above for directions.');
					return;
				}
				// Collapsed in the meantime → don't resurrect.
				if (!document.contains(tr)) { return; }
				mount();
			});
		}
	}

	function toggleDetail(btn) {
		var row = btn.closest('tr');
		var reportId = btn.dataset.reportView;
		var next = row.nextElementSibling;
		if (next && next.classList.contains('dfc-report-detail')) {
			// Collapse: remove the map instance BEFORE the row so a
			// re-expand never hits "Map container already initialized".
			destroyDetailMap(reportId);
			next.remove();
			btn.setAttribute('aria-expanded', 'false');
			return;
		}
		btn.disabled = true;
		api((urls.apiReport || '').replace('__ID__', reportId), 'GET').then(function (res) {
			btn.disabled = false;
			var r = res.body && res.body.report;
			if (!r) { return; }
			var fields = {};
			var fieldOrder = [];
			(r.fields || []).forEach(function (f) {
				fields[f.key] = { type: f.type || '', options: f.options || null, label: pickI18n(f.label) || f.key };
				fieldOrder.push(f.key);
			});
			var attachments = {};
			(r.attachments || []).forEach(function (a) {
				if (a && a.tempId) { attachments[a.tempId] = a; }
			});
			// Field order first, then orphaned answers (e.g. deleted fields).
			var answers = r.answers || {};
			var keys = fieldOrder.filter(function (k) {
				return Object.prototype.hasOwnProperty.call(answers, k);
			});
			Object.keys(answers).forEach(function (k) {
				if (keys.indexOf(k) === -1) { keys.push(k); }
			});
			var rows = keys.map(function (k) {
				var rendered = renderAnswer(fields[k], answers[k], attachments);
				return '<dt>' + esc(fields[k] ? fields[k].label : k) + '</dt><dd>' +
					(rendered === null || rendered === '' ? esc('—') : rendered) + '</dd>';
			}).join('');
			if (!rows) { rows = '<dd class="dfc-hint">' + esc(t('No answers stored.')) + '</dd>'; }
			var tr = document.createElement('tr');
			tr.className = 'dfc-report-detail';
			var detailId = 'dfc-report-detail-' + reportId;
			tr.id = detailId;
			tr.innerHTML = '<td colspan="8"><dl class="dfc-report-detail__answers">' + rows + '</dl></td>';
			btn.setAttribute('aria-expanded', 'true');
			btn.setAttribute('aria-controls', detailId);
			row.after(tr);

			var coords = firstLocation(fields, fieldOrder, answers);
			if (coords) {
				mountDetailMap(tr, reportId, coords);
			}
		}).catch(function () {
			btn.disabled = false;
			if (DFC.toast) { DFC.toast('error', t('Could not load report details.')); }
		});
	}
})();
