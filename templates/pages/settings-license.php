<?php
/**
 * DefectCheck settings — license.
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);

script('defectcheck', 'pages/settings');

$_['pageId'] = 'settings-license';
$_['pageTitle'] = $l->t('License');
$_['pageHelp'] = $l->t('Your DFC2 license unlocks more forms, embeds, and field types.');
$_['pageIcon'] = 'key';
$_['settingsSection'] = 'license';

include __DIR__ . '/_chrome.php';
?>
<section class="dfc-panel" id="dfc-settings-license" data-dfc-section="license" aria-labelledby="dfc-settings-heading">
	<h2 id="dfc-settings-heading" class="dfc-sr-only"><?php p($_['pageTitle']); ?></h2>
	<div id="dfc-settings-body" aria-live="polite"><p class="dfc-hint"><?php p($l->t('Loading…')); ?></p></div>
	<div class="dfc-actions">
		<button type="button" id="dfc-settings-save" class="dfc-btn dfc-btn--primary"><?php p($l->t('Save')); ?></button>
		<span id="dfc-settings-status" role="status" aria-live="polite"></span>
	</div>
</section>
<?php include __DIR__ . '/../common/page-end.php'; ?>
