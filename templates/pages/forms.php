<?php
/**
 * DefectCheck main page — form list + builder (JS app on top of admin API).
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);


$_['pageId'] = 'forms';
$_['pageTitle'] = $l->t('Forms');
$_['pageHelp'] = $l->t('Define what reporters see. Each published form is a public link.');
$_['pageIcon'] = 'clipboard-list';
$_['pageActions'] = !empty($_['isAppAdmin']) ? [
	['id' => 'dfc-new-form', 'label' => $l->t('New form'), 'primary' => true, 'icon' => 'plus'],
] : [];

include __DIR__ . '/_chrome.php';
script('defectcheck', 'pages/forms');

?>

<section class="dfc-panel" aria-labelledby="dfc-forms-heading">
	<h2 id="dfc-forms-heading" class="dfc-sr-only"><?php p($l->t('Your forms')); ?></h2>
	<?php if (empty($_['ticketcheckAvailable'])): ?>
		<div class="dfc-error" role="alert">
			<?php p($l->t('TicketCheck is not enabled. DefectCheck requires it — install or enable TicketCheck, then reload.')); ?>
		</div>
	<?php endif; ?>
	<div id="dfc-forms-list" class="dfc-list" aria-live="polite">
		<p class="dfc-hint"><?php p($l->t('Loading…')); ?></p>
	</div>
</section>

<section id="dfc-presets" class="dfc-panel" hidden aria-labelledby="dfc-presets-heading">
	<h3 id="dfc-presets-heading"><?php p($l->t('Start from a preset')); ?></h3>
	<div id="dfc-preset-cards" class="dfc-cards"></div>
</section>

<?php include __DIR__ . '/../common/page-end.php'; ?>
