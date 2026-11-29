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
	<?php else: ?>
		<p class="dfc-hint"><?php p($l->t('Each form is a public defect-intake page — every submitted report becomes a ticket in TicketCheck.')); ?></p>
	<?php endif; ?>
	<div id="dfc-forms-list" class="dfc-list" aria-live="polite">
		<p class="dfc-hint"><?php p($l->t('Loading…')); ?></p>
	</div>
</section>

<section id="dfc-presets" class="dfc-panel" hidden aria-labelledby="dfc-presets-heading">
	<h3 id="dfc-presets-heading"><?php p($l->t('Start from a preset')); ?></h3>
	<?php
	foreach (\OCA\DefectCheck\Service\PresetCatalog::list($l) as $dfcPreset):
		if (empty($dfcPreset['icon'])) continue;
	?>
		<template data-dfc-icon="<?php p($dfcPreset['icon']); ?>"><?php print_unescaped(\OCA\DefectCheck\Service\IconCatalog::render($dfcPreset['icon'], 'dfc-card--preset__svg')); ?></template>
	<?php endforeach; ?>
	<div id="dfc-preset-cards" class="dfc-cards"></div>
</section>

<?php include __DIR__ . '/../common/page-end.php'; ?>
