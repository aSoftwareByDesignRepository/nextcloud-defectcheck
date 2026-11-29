<?php
/**
 * DefectCheck reports page — submitted reports per form (read-only) with
 * spatial overview map, stats strip, and server-side filters (geo-map
 * consolidation spec 2026-12).
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);


$_['pageId'] = 'reports';
$_['pageTitle'] = $l->t('Reports');
$_['pageHelp'] = $l->t('Every submitted report becomes a ticket in TicketCheck — newest first. Ticket numbers open the ticket there.');
$_['pageIcon'] = 'inbox';

include __DIR__ . '/_chrome.php';
style('defectcheck', 'geo-map');
script('defectcheck', 'common/geo-map');
script('defectcheck', 'pages/reports');

$mapJson = json_encode($_['mapConfig'] ?? [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

?>

<section class="dfc-panel" aria-labelledby="dfc-reports-heading">
	<h2 id="dfc-reports-heading" class="dfc-sr-only"><?php p($l->t('Reports')); ?></h2>
	<div class="dfc-field dfc-field--inline">
		<label for="dfc-report-form"><?php p($l->t('Form')); ?></label>
		<select id="dfc-report-form" class="dfc-select"></select>
	</div>
</section>

<section id="dfc-reports-overview" class="dfc-panel dfc-reports-overview"
	aria-labelledby="dfc-overview-heading" data-dfc-map="<?php p($mapJson); ?>" hidden>
	<div class="dfc-reports-overview__head">
		<h2 id="dfc-overview-heading"><?php p($l->t('Overview')); ?></h2>
		<button type="button" id="dfc-overview-toggle"
			class="dfc-btn dfc-btn--secondary dfc-btn--sm"
			aria-expanded="true" aria-controls="dfc-reports-overview-body">
			<?php p($l->t('Collapse')); ?>
		</button>
	</div>
	<div id="dfc-reports-overview-body">
		<div id="dfc-reports-stats" class="dfc-stat-strip" role="group"
			aria-label="<?php p($l->t('Report statistics')); ?>"></div>
		<div id="dfc-reports-map" class="dfc-geo-map dfc-geo-map--overview"
			role="region" aria-label="<?php p($l->t('Map of located reports')); ?>"></div>
		<p id="dfc-reports-map-empty" class="dfc-empty" hidden></p>
		<p id="dfc-reports-cap-note" class="dfc-hint" hidden></p>
		<div id="dfc-reports-legend" class="dfc-legend" role="list"
			aria-label="<?php p($l->t('Category legend')); ?>" hidden></div>
	</div>
</section>

<section class="dfc-panel" aria-labelledby="dfc-reports-list-heading">
	<h2 id="dfc-reports-list-heading" class="dfc-sr-only"><?php p($l->t('Report list')); ?></h2>
	<div class="dfc-quick-filters" role="group"
		aria-label="<?php p($l->t('Filter reports')); ?>">
		<div class="dfc-field">
			<label class="dfc-quick-filters__label" for="dfc-report-search"><?php p($l->t('Search by reference code')); ?></label>
			<input type="search" id="dfc-report-search" class="dfc-input" autocomplete="off" spellcheck="false">
		</div>
		<div id="dfc-report-pills" class="dfc-filter-bar" hidden></div>
	</div>
	<div id="dfc-reports-list" class="dfc-list" aria-live="polite"></div>
</section>

<?php include __DIR__ . '/../common/page-end.php'; ?>
