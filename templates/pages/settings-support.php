<?php
/**
 * DefectCheck settings — Support.
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);

$_['pageId'] = 'settings-support';
$_['pageTitle'] = $l->t('Support');
$_['pageHelp'] = $l->t('Help, feedback and how to support the project.');
$_['pageIcon'] = 'help';
$_['settingsSection'] = 'support';

include __DIR__ . '/_chrome.php';
?>
<section class="dfc-panel" aria-labelledby="dfc-support-heading">
	<h2 id="dfc-support-heading"><?php p($l->t('Support')); ?></h2>
	<?php include __DIR__ . '/../parts/support-us-section.php'; ?>
</section>
<?php include __DIR__ . '/../common/page-end.php'; ?>
