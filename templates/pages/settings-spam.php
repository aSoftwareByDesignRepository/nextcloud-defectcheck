<?php
/**
 * DefectCheck settings — spam.
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);


$_['pageId'] = 'settings-spam';
$_['pageTitle'] = $l->t('Spam protection');
$_['pageHelp'] = $l->t('Rate limits and upload caps for the public forms.');
$_['pageIcon'] = 'shield';
$_['settingsSection'] = 'spam';

include __DIR__ . '/_chrome.php';
script('defectcheck', 'pages/settings');

?>
<section class="dfc-panel" id="dfc-settings-spam" data-dfc-section="spam" aria-labelledby="dfc-settings-heading">
	<h2 id="dfc-settings-heading" class="dfc-sr-only"><?php p($_['pageTitle']); ?></h2>
	<div id="dfc-settings-body" aria-live="polite"><p class="dfc-hint"><?php p($l->t('Loading…')); ?></p></div>
	<div class="dfc-actions">
		<button type="button" id="dfc-settings-save" class="dfc-btn dfc-btn--primary"><?php p($l->t('Save')); ?></button>
		<span id="dfc-settings-status" role="status" aria-live="polite"></span>
	</div>
</section>
<?php include __DIR__ . '/../common/page-end.php'; ?>
