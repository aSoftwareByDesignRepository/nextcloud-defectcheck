<?php
/**
 * DefectCheck main page — form list + builder (JS app on top of admin API).
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);

script('defectcheck', 'pages/forms');

$_['pageId'] = 'forms';
$_['pageTitle'] = $l->t('Forms');
$_['pageHelp'] = $l->t('Define what reporters see. Each published form is a public link.');
$_['pageIcon'] = 'clipboard-list';
$_['pageActions'] = !empty($_['isAppAdmin']) ? [
	['id' => 'dfc-new-form', 'label' => $l->t('New form'), 'primary' => true, 'icon' => 'plus'],
] : [];

include __DIR__ . '/_chrome.php';
?>

<section class="dfc-panel" aria-labelledby="dfc-forms-heading">
	<h2 id="dfc-forms-heading" class="dfc-sr-only"><?php p($l->t('Your forms')); ?></h2>
	<?php if (empty($_['ticketcheckAvailable'])): ?>
		<div class="dfc-error" role="alert">
			<?php p($l->t('TicketCheck is not enabled. DefectCheck requires it — install or enable TicketCheck, then reload.')); ?>
		</div>
	<?php endif; ?>
	<div id="dfc-forms-list" class="dfc-list" aria-live="polite">
		<p class="dfc-hint"><?php p($l->t('Loading…')); ?></p>
	</div>
</section>

<section id="dfc-presets" class="dfc-panel" hidden aria-labelledby="dfc-presets-heading">
	<h3 id="dfc-presets-heading"><?php p($l->t('Start from a preset')); ?></h3>
	<div id="dfc-preset-cards" class="dfc-cards"></div>
</section>

<dialog id="dfc-form-dialog" class="dfc-dialog" aria-labelledby="dfc-form-dialog-title">
	<div class="dfc-dialog__inner" id="dfc-form-editor">
		<h3 id="dfc-form-dialog-title"><?php p($l->t('Form')); ?></h3>
		<div id="dfc-editor-body"></div>
		<div class="dfc-dialog__actions">
			<button type="button" class="dfc-btn dfc-btn--secondary" id="dfc-editor-cancel"><?php p($l->t('Cancel')); ?></button>
			<button type="button" class="dfc-btn dfc-btn--primary" id="dfc-editor-save"><?php p($l->t('Save')); ?></button>
		</div>
	</div>
</dialog>

<?php include __DIR__ . '/../common/page-end.php'; ?>
