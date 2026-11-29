<?php
/**
 * DefectCheck settings — map.
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);

style('defectcheck', 'geo-map');

$_['pageId'] = 'settings-map';
$_['pageTitle'] = $l->t('Map');
$_['pageHelp'] = $l->t('Tile source and default view for the location pin picker on public forms.');
$_['pageIcon'] = 'map-pin';
$_['settingsSection'] = 'map';

include __DIR__ . '/_chrome.php';
script('defectcheck', 'common/geo-map');
script('defectcheck', 'pages/settings');

?>
<section class="dfc-panel" id="dfc-settings-map" data-dfc-section="map" aria-labelledby="dfc-settings-heading">
	<h2 id="dfc-settings-heading" class="dfc-sr-only"><?php p($_['pageTitle']); ?></h2>
	<div id="dfc-settings-body" aria-live="polite"><p class="dfc-hint"><?php p($l->t('Loading…')); ?></p></div>
	<div class="dfc-actions">
		<button type="button" id="dfc-settings-save" class="dfc-btn dfc-btn--primary"><?php p($l->t('Save')); ?></button>
		<span id="dfc-settings-status" role="status" aria-live="polite"></span>
	</div>
</section>
<?php include __DIR__ . '/../common/page-end.php'; ?>
