<?php
/**
 * DefectCheck settings — access.
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);

script('defectcheck', 'pages/settings');

$_['pageId'] = 'settings-access';
$_['pageTitle'] = $l->t('Access');
$_['pageHelp'] = $l->t('Who may open DefectCheck in Nextcloud.');
$_['pageIcon'] = 'users';
$_['settingsSection'] = 'access';

include __DIR__ . '/_chrome.php';
?>
<section class="dfc-panel" id="dfc-settings-access" data-dfc-section="access" aria-labelledby="dfc-settings-heading">
	<h2 id="dfc-settings-heading" class="dfc-sr-only"><?php p($_['pageTitle']); ?></h2>
	<div id="dfc-settings-body" aria-live="polite"><p class="dfc-hint"><?php p($l->t('Loading…')); ?></p></div>
	<div class="dfc-actions">
		<button type="button" id="dfc-settings-save" class="dfc-btn dfc-btn--primary"><?php p($l->t('Save')); ?></button>
		<span id="dfc-settings-status" role="status" aria-live="polite"></span>
	</div>
</section>
<?php include __DIR__ . '/../common/page-end.php'; ?>
