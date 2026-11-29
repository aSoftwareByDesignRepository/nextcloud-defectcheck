<?php
/**
 * DefectCheck settings — access.
 *
 * Door model (family principle 12): app administrators always get in;
 * Restricted mode adds the allowlists below; Open mode admits every
 * signed-in user. People/groups are picked via directory comboboxes —
 * never raw uid typing (family ACCESS-AND-DIRECTORY-PICKERS rule).
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);


$_['pageId'] = 'settings-access';
$_['pageTitle'] = $l->t('Access');
$_['pageHelp'] = $l->t('Who may open DefectCheck in Nextcloud.');
$_['pageIcon'] = 'users';
$_['settingsSection'] = 'access';

$accessMode = (string)($_['accessMode'] ?? 'open');
$appAdmins = is_array($_['accessAppAdmins'] ?? null) ? $_['accessAppAdmins'] : [];
$allowedUsers = is_array($_['accessAllowedUsers'] ?? null) ? $_['accessAllowedUsers'] : [];
$allowedGroups = is_array($_['accessAllowedGroups'] ?? null) ? $_['accessAllowedGroups'] : [];
$failClosed = !empty($_['accessFailClosed']);

$picker = static function (string $prefix, string $labelId, string $label, array $items, string $chipsLabel, string $hint, $l): void {
	?>
	<div class="dfc-field dfc-picker" id="<?php p($prefix); ?>"
		data-initial="<?php p(json_encode($items, JSON_UNESCAPED_UNICODE)); ?>">
		<label for="<?php p($prefix); ?>-search" id="<?php p($labelId); ?>"><?php p($label); ?></label>
		<input type="search" id="<?php p($prefix); ?>-search" autocomplete="off" spellcheck="false"
			role="combobox" aria-expanded="false" aria-controls="<?php p($prefix); ?>-results"
			aria-autocomplete="list" placeholder="<?php p($l->t('Search by name or login…')); ?>">
		<ul id="<?php p($prefix); ?>-results" class="dfc-picker__results" role="listbox" hidden></ul>
		<ul id="<?php p($prefix); ?>-chips" class="dfc-picker__chips" role="list"
			aria-label="<?php p($chipsLabel); ?>"></ul>
		<p class="dfc-field__hint"><?php p($hint); ?></p>
	</div>
	<?php
};

include __DIR__ . '/_chrome.php';
script('defectcheck', 'pages/settings');

?>
<section class="dfc-panel" id="dfc-settings-access" data-dfc-section="access" aria-labelledby="dfc-settings-heading">
	<h2 id="dfc-settings-heading" class="dfc-sr-only"><?php p($_['pageTitle']); ?></h2>

	<p class="dfc-hint">
		<?php p($l->t('App administrators and Nextcloud admins always have access. In Restricted mode only the people and groups below may open DefectCheck.')); ?>
	</p>

	<div class="dfc-field">
		<label for="dfc-access-mode"><?php p($l->t('Access mode')); ?></label>
		<select id="dfc-access-mode" class="dfc-select">
			<option value="open" <?php if ($accessMode !== 'restricted') { p('selected'); } ?>><?php p($l->t('Open — every signed-in user')); ?></option>
			<option value="restricted" <?php if ($accessMode === 'restricted') { p('selected'); } ?>><?php p($l->t('Restricted — only the allowlists below')); ?></option>
		</select>
	</div>

	<div id="dfc-access-failclosed" class="dfc-error" role="alert" <?php if (!$failClosed) { p('hidden'); } ?>>
		<?php p($l->t('Restricted mode is on but all allowlists are empty — right now only app administrators can open DefectCheck.')); ?>
	</div>

	<div id="dfc-access-allowlists" <?php if ($accessMode !== 'restricted') { p('hidden'); } ?>>
		<?php
		$picker('dfc-access-groups', 'dfc-access-groups-label', $l->t('Allowed groups'), $allowedGroups,
			$l->t('Selected allowed groups'), $l->t('Group members may open DefectCheck.'), $l);
		$picker('dfc-access-users', 'dfc-access-users-label', $l->t('Allowed users'), $allowedUsers,
			$l->t('Selected allowed users'), $l->t('These people may open DefectCheck even outside the allowed groups.'), $l);
		?>
	</div>

	<?php
	$picker('dfc-app-admins', 'dfc-app-admins-label', $l->t('App administrators'), $appAdmins,
		$l->t('Selected app administrators'), $l->t('App administrators configure all settings and are always allowed in.'), $l);
	?>

	<div class="dfc-actions">
		<button type="button" id="dfc-settings-save" class="dfc-btn dfc-btn--primary"><?php p($l->t('Save')); ?></button>
		<span id="dfc-settings-status" role="status" aria-live="polite"></span>
	</div>
</section>
<?php include __DIR__ . '/../common/page-end.php'; ?>
