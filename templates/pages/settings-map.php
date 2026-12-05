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

$mapTileUrl = (string)($_['mapTileUrl'] ?? '');
$mapTileAttribution = (string)($_['mapTileAttribution'] ?? '');
$mapCenterLat = (float)($_['mapCenterLat'] ?? 51.1657);
$mapCenterLng = (float)($_['mapCenterLng'] ?? 10.4515);
$mapZoom = (int)($_['mapZoom'] ?? 5);

include __DIR__ . '/_chrome.php';
script('defectcheck', 'common/geo-map');
script('defectcheck', 'pages/settings');

?>
<section class="dfc-panel" id="dfc-settings-map" data-dfc-section="map" aria-labelledby="dfc-settings-heading">
	<h2 id="dfc-settings-heading" class="dfc-sr-only"><?php p($_['pageTitle']); ?></h2>

	<div class="dfc-callout dfc-callout--info dfc-map-policy">
		<h3 class="dfc-callout__title"><?php p($l->t('Map tiles and privacy')); ?></h3>
		<p><?php p($l->t('Every visitor’s browser contacts the tile server directly. The standard OpenStreetMap tiles are only for light use and require visible attribution. For a busy or production site, use your own tile server or a commercial provider.')); ?></p>
		<p><a href="https://operations.osmfoundation.org/policies/tiles/" target="_blank" rel="noopener noreferrer"><?php p($l->t('OpenStreetMap tile usage policy (external link)')); ?><span class="dfc-sr-only"><?php p($l->t('(opens in a new tab)')); ?></span></a></p>
	</div>

	<form id="dfc-map-settings-form" class="dfc-map-settings" novalidate>
		<fieldset class="dfc-map-section">
			<legend><?php p($l->t('1. Choose the tile service')); ?></legend>
			<div class="dfc-field">
				<label for="dfc-map-tile-url"><?php p($l->t('Tile server URL')); ?></label>
				<input type="url" class="dfc-input" id="dfc-map-tile-url" name="mapTileUrl"
					value="<?php p($mapTileUrl); ?>" placeholder="https://tile.openstreetmap.org/{z}/{x}/{y}.png"
					spellcheck="false" maxlength="2048" required aria-describedby="dfc-map-tile-url-help">
				<p class="dfc-field__hint" id="dfc-map-tile-url-help"><?php p($l->t('Use HTTPS and include {z}, {x}, and {y}. Do not put a user name or password in the URL.')); ?></p>
			</div>
			<div class="dfc-field">
				<label for="dfc-map-attribution"><?php p($l->t('Tile attribution')); ?></label>
				<textarea class="dfc-textarea" id="dfc-map-attribution" name="mapTileAttribution" rows="3" maxlength="500" required
					spellcheck="false" aria-describedby="dfc-map-attribution-help"><?php p($mapTileAttribution); ?></textarea>
				<p class="dfc-field__hint" id="dfc-map-attribution-help"><?php p($l->t('Shown on every map. Keep the attribution required by your tile provider visible.')); ?></p>
			</div>
			<button type="button" id="dfc-map-reset-osm" class="dfc-btn dfc-btn--secondary dfc-map-reset">
				<?php p($l->t('Use recommended OpenStreetMap settings')); ?>
			</button>
		</fieldset>

		<fieldset class="dfc-map-section">
			<legend><?php p($l->t('2. Choose the first map view')); ?></legend>
			<div class="dfc-map-coordinate-grid">
				<div class="dfc-field">
					<label for="dfc-map-lat"><?php p($l->t('Center latitude')); ?></label>
					<input type="number" class="dfc-input" id="dfc-map-lat" name="mapCenterLat" step="any" min="-90" max="90"
						value="<?php p((string)$mapCenterLat); ?>" required>
				</div>
				<div class="dfc-field">
					<label for="dfc-map-lng"><?php p($l->t('Center longitude')); ?></label>
					<input type="number" class="dfc-input" id="dfc-map-lng" name="mapCenterLng" step="any" min="-180" max="180"
						value="<?php p((string)$mapCenterLng); ?>" required>
				</div>
				<div class="dfc-field">
					<label for="dfc-map-zoom"><?php p($l->t('Default zoom')); ?></label>
					<input type="number" class="dfc-input" id="dfc-map-zoom" name="mapZoom" min="1" max="19"
						value="<?php p((string)$mapZoom); ?>" required>
				</div>
			</div>
			<p class="dfc-hint" id="dfc-map-preview-help"><?php p($l->t('Click the map to set the center reporters see first. Drag the pin to fine-tune. Zooming the map updates the default zoom.')); ?></p>
			<div id="dfc-map-preview" class="dfc-map-preview" aria-describedby="dfc-map-preview-help"></div>
		</fieldset>

		<div class="dfc-form-actions dfc-map-actions">
			<button type="submit" id="dfc-settings-save" class="dfc-btn dfc-btn--primary"><?php p($l->t('Save map settings')); ?></button>
			<span id="dfc-settings-status" role="status" aria-live="polite"></span>
		</div>
	</form>
</section>
<?php include __DIR__ . '/../common/page-end.php'; ?>
