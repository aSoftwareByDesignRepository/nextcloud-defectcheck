<?php
/**
 * DefectCheck settings — transfer (test → production).
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);

style('defectcheck', 'common/transfer');

$_['pageId'] = 'settings-transfer';
$_['pageTitle'] = $l->t('Transfer configuration');
$_['pageHelp'] = $l->t('Copy all settings, catalogues and data between a test and a production instance — one encrypted file, dry-run before anything is written.');
$_['pageIcon'] = 'share';
$_['settingsSection'] = 'transfer';

include __DIR__ . '/_chrome.php';
script('defectcheck', 'transfer-bridge');
script('defectcheck', 'transfer');

?>
<div id="dfc-settings-transfer" data-dfc-section="transfer">
	<?php include __DIR__ . '/../parts/settings/transfer.php'; ?>
</div>
<?php include __DIR__ . '/../common/page-end.php'; ?>
