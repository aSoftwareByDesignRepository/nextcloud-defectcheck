<?php
/**
 * DefectCheck reports page — submitted reports per form (read-only).
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);


$_['pageId'] = 'reports';
$_['pageTitle'] = $l->t('Reports');
$_['pageHelp'] = $l->t('Every submitted report becomes a ticket in TicketCheck — newest first. Ticket numbers open the ticket there.');
$_['pageIcon'] = 'inbox';

include __DIR__ . '/_chrome.php';
script('defectcheck', 'pages/reports');

?>

<section class="dfc-panel" aria-labelledby="dfc-reports-heading">
	<h2 id="dfc-reports-heading" class="dfc-sr-only"><?php p($l->t('Reports')); ?></h2>
	<div class="dfc-field dfc-field--inline">
		<label for="dfc-report-form"><?php p($l->t('Form')); ?></label>
		<select id="dfc-report-form" class="dfc-select"></select>
	</div>
	<div id="dfc-reports-list" class="dfc-list" aria-live="polite"></div>
</section>

<?php include __DIR__ . '/../common/page-end.php'; ?>
