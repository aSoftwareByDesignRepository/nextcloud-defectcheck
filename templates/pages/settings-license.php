<?php
/**
 * DefectCheck settings — license.
 *
 * Renders the canonical Check-family license UX (dfc-license-* classes from
 * the synced license-page pack) with DefectCheck's actual quota model —
 * published forms + external embeds, not mobile seats/devices.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);


$_['pageId'] = 'settings-license';
$_['pageTitle'] = $l->t('License');
$_['pageHelp'] = $l->t('Your DFC2 license unlocks more forms, embeds, and field types.');
$_['pageIcon'] = 'key';
$_['settingsSection'] = 'license';

$state = is_array($_['licenseState'] ?? null) ? $_['licenseState'] : [];
$licensed = !empty($state['licensed']);
$expired = !empty($state['expired']);
$validUntil = (string)($state['validUntil'] ?? '');
$customerId = (string)($state['customerId'] ?? '');
$formsUsed = (int)($_['licenseFormsUsed'] ?? 0);
$formsLimit = (int)($_['licenseFormsLimit'] ?? 1);
$embedsLimit = (int)($_['licenseEmbedsLimit'] ?? 0);
$instanceId = (string)($_['licenseInstanceId'] ?? '');
$apiLicense = (string)($_['licenseApiUrl'] ?? '');
$apiClear = (string)($_['licenseClearApiUrl'] ?? '');

$expiresSoon = false;
if ($licensed && $validUntil !== '') {
	$until = \DateTimeImmutable::createFromFormat('Y-m-d', $validUntil);
	if ($until !== false) {
		$daysLeft = (int)(new \DateTimeImmutable('today'))->diff($until)->format('%r%a');
		$expiresSoon = $daysLeft >= 0 && $daysLeft <= 30;
	}
}

$tile = static function (string $label, string $value, string $variant, string $meterLabel = '', int $used = 0, int $limit = 0): void {
	$pct = $limit > 0 ? min(100, (int)round($used / $limit * 100)) : 0;
	?>
	<article class="dfc-license-stat-tile dfc-license-stat-tile--<?php p($variant); ?>" aria-label="<?php p($label); ?>">
		<p class="dfc-license-stat-tile__label"><?php p($label); ?></p>
		<p class="dfc-license-stat-tile__value"><?php p($value); ?></p>
		<?php if ($meterLabel !== ''): ?>
		<div class="dfc-license-meter" role="meter" aria-valuemin="0"
			aria-valuemax="<?php p((string)max(1, $limit)); ?>" aria-valuenow="<?php p((string)$used); ?>"
			aria-label="<?php p($meterLabel); ?>">
			<div class="dfc-license-meter__fill <?php echo $limit > 0 && $used >= $limit ? 'dfc-license-meter__fill--full' : ''; ?>"
				style="width: <?php p((string)$pct); ?>%;"></div>
		</div>
		<?php endif; ?>
	</article>
	<?php
};

include __DIR__ . '/_chrome.php';
script('defectcheck', 'pages/settings');

?>
<section class="dfc-panel" id="dfc-settings-license" data-dfc-section="license" aria-labelledby="dfc-settings-heading"
	data-api-license="<?php p($apiLicense); ?>"
	data-api-clear-license="<?php p($apiClear); ?>">
	<h2 id="dfc-settings-heading" class="dfc-sr-only"><?php p($_['pageTitle']); ?></h2>

	<span id="dfc-license-live" class="dfc-sr-only" role="status" aria-live="polite" aria-atomic="true"></span>
	<div id="dfc-license-feedback" class="dfc-license-feedback" role="alert" hidden></div>

	<?php if (!$licensed): ?>
	<aside class="dfc-license-callout dfc-license-callout--<?php echo $expired ? 'warning' : 'info'; ?>" role="region"
		aria-labelledby="dfc-license-callout-title">
		<div class="dfc-license-callout__body">
			<h3 id="dfc-license-callout-title" class="dfc-license-callout__title">
				<?php p($expired ? $l->t('Your license has expired.') : $l->t('No license yet')); ?>
			</h3>
			<p class="dfc-license-callout__text">
				<?php p($expired
					? $l->t('Paste a current DFC2 license key below to re-enable the licensed features.')
					: $l->t('Free plan: 1 published form and no external embeds. Paste a DFC2 key below to unlock more forms, embeds, and field types — the web app stays free.')); ?>
			</p>
			<div class="dfc-license-callout__actions">
				<a class="dfc-license-btn dfc-license-btn--secondary dfc-license-btn--sm"
					href="mailto:info@software-by-design.de?subject=<?php p(rawurlencode('DefectCheck DFC2 license')); ?>">
					<?php p($l->t('Purchase or renew license')); ?>
				</a>
				<a class="dfc-license-btn dfc-license-btn--secondary dfc-license-btn--sm"
					href="https://nextcloud.software-by-design.de/" target="_blank" rel="noopener noreferrer">
					<?php p($l->t('Software by Design — Nextcloud Apps')); ?>
					<span class="dfc-sr-only"><?php p($l->t('(opens in a new tab)')); ?></span>
				</a>
			</div>
		</div>
	</aside>
	<?php endif; ?>

	<div class="dfc-license-overview" aria-label="<?php p($l->t('License overview')); ?>">
		<div class="dfc-license-stat-grid">
			<article class="dfc-license-stat-tile <?php echo $licensed ? 'dfc-license-stat-tile--success' : ($expired ? 'dfc-license-stat-tile--warning' : 'dfc-license-stat-tile--neutral'); ?>">
				<p class="dfc-license-stat-tile__label"><?php p($l->t('Status')); ?></p>
				<p class="dfc-license-stat-tile__value">
					<span class="dfc-license-badge <?php echo $licensed ? 'dfc-license-badge--success' : 'dfc-license-badge--warning'; ?>">
						<?php p($licensed ? $l->t('Active') : ($expired ? $l->t('Expired') : $l->t('Not configured'))); ?>
					</span>
				</p>
				<?php if ($validUntil !== ''): ?>
				<p class="dfc-license-stat-tile__meta">
					<span class="dfc-license-stat__meta-label"><?php p($l->t('Valid until')); ?>:</span>
					<span><?php p($validUntil); ?><?php echo $expiresSoon ? ' · ' . $l->t('expires soon') : ''; ?></span>
				</p>
				<?php endif; ?>
				<?php if ($customerId !== ''): ?>
				<p class="dfc-license-stat-tile__meta">
					<span class="dfc-license-stat__meta-label"><?php p($l->t('Customer')); ?>:</span>
					<span><?php p($customerId); ?></span>
				</p>
				<?php endif; ?>
			</article>
			<?php
			$tile($l->t('Published forms'), $formsUsed . ' / ' . $formsLimit, 'primary', $l->t('Published forms used'), $formsUsed, $formsLimit);
			$tile($l->t('External embeds'), '0 / ' . $embedsLimit, 'primary', $l->t('External embeds used'), 0, $embedsLimit);
			?>
		</div>
	</div>

	<div class="dfc-license-card" aria-labelledby="dfc-license-key-heading">
		<header class="dfc-license-card__header">
			<div class="dfc-license-card__header-text">
				<h3 id="dfc-license-key-heading" class="dfc-license-card__title"><?php p($l->t('Organisation license')); ?></h3>
				<p class="dfc-license-card__lead"><?php p($l->t('Paste the DFC2 license key you received after purchase. One key per organisation.')); ?></p>
			</div>
		</header>
		<div class="dfc-license-card__body">
			<div class="dfc-license-form">
				<label for="dfc-license-key-input" class="dfc-license-field__label"><?php p($l->t('License key')); ?></label>
				<textarea id="dfc-license-key-input" class="dfc-license-key-input" name="licenseKey" rows="4"
					spellcheck="false" autocomplete="off" aria-describedby="dfc-license-key-hint"
					placeholder="DFC2.…"></textarea>
				<p id="dfc-license-key-hint" class="dfc-license-field__hint"><?php p($l->t('Format: DFC2 followed by a signed payload.')); ?></p>
				<p class="dfc-field-error" id="dfc-license-key-error" role="alert" hidden></p>
				<?php if ($instanceId !== ''): ?>
				<div class="dfc-license-instance-box" role="note" aria-labelledby="dfc-license-instance-label">
					<p id="dfc-license-instance-label" class="dfc-license-field__label"><?php p($l->t('Nextcloud instance ID')); ?></p>
					<p class="dfc-license-field__hint"><?php p($l->t('Provide this ID when ordering a license so the key can be bound to this server.')); ?></p>
					<code class="dfc-license-instance-id"><?php p($instanceId); ?></code>
				</div>
				<?php endif; ?>
				<div class="dfc-license-form__actions">
					<button type="button" id="dfc-license-save" class="dfc-license-btn dfc-license-btn--primary">
						<?php p($l->t('Save license')); ?>
					</button>
					<?php if ($licensed): ?>
					<button type="button" id="dfc-license-remove" class="dfc-license-btn dfc-license-btn--danger dfc-license-btn--sm">
						<?php p($l->t('Remove license')); ?>
					</button>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
</section>
<?php include __DIR__ . '/../common/page-end.php'; ?>
