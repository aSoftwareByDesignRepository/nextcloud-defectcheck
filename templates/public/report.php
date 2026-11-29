<?php
/** @var \OCP\IL10N $l */
/** @var array $_ */
declare(strict_types=1);

style('defectcheck', 'common/tokens');
style('defectcheck', 'geo-map');
style('defectcheck', 'public');
script('defectcheck', 'common/geo-map');
script('defectcheck', 'pages/report');
?>
<div id="content" class="dfc-public" data-dfc-page="report"
	data-slug="<?php p((string)($_['slug'] ?? '')); ?>"
	data-api-form="<?php p((string)($_['apiBase'] ?? '')); ?>"
	data-api-submit="<?php p((string)($_['submitUrl'] ?? '')); ?>"
	data-api-attach="<?php p((string)($_['attachmentsUrl'] ?? '')); ?>"
	data-api-tracking="<?php p((string)($_['trackingUrl'] ?? '')); ?>">
	<main class="dfc-public-main" id="main-content">
		<a class="dfc-skip" href="#dfc-report-form"><?php p($l->t('Skip to form')); ?></a>

		<header class="dfc-public-header">
			<h1 id="dfc-form-title"><?php p($l->t('Report a defect')); ?></h1>
			<p id="dfc-form-description" class="dfc-public-lead"></p>
			<p id="dfc-unavailable" class="dfc-public-maintenance" role="alert" hidden>
				<?php p($l->t('This service is temporarily unavailable. Please try again later.')); ?>
			</p>
			<noscript>
				<p class="dfc-honesty" role="note"><?php p($l->t('This form needs JavaScript. Please enable it to send a report.')); ?></p>
			</noscript>
		</header>

		<div id="dfc-form-error" class="dfc-error" role="alert" tabindex="-1" hidden></div>
		<div id="dfc-form-status" class="dfc-sr-only" role="status" aria-live="polite"></div>

		<form id="dfc-report-form" class="dfc-form dfc-form--card" method="post" action="" novalidate hidden>
			<!-- Honeypot — name injected by JS from the API payload; bots fill
			     it, humans never see it. -->
			<div class="dfc-hp" aria-hidden="true">
				<label><span><?php p($l->t('Website')); ?></span>
					<input type="text" name="dfc_hp" id="dfc-hp-input" tabindex="-1" autocomplete="off">
				</label>
			</div>

			<div id="dfc-fields"></div>

			<details id="dfc-contact-details" class="dfc-contact-opt" hidden>
				<summary><?php p($l->t('Optional: get status updates')); ?></summary>
				<div class="dfc-field">
					<label for="dfc-contact-email"><?php p($l->t('E-mail address')); ?></label>
					<input id="dfc-contact-email" name="contact_email" type="email" autocomplete="email" maxlength="320">
					<p class="dfc-hint"><?php p($l->t('Only used to send you a link where you can follow the status.')); ?></p>
					<p class="dfc-field-error" id="dfc-contact-email-error" role="alert" hidden></p>
				</div>
				<div class="dfc-field">
					<label for="dfc-contact-name"><?php p($l->t('Name (optional)')); ?></label>
					<input id="dfc-contact-name" name="contact_name" type="text" autocomplete="name" maxlength="190">
				</div>
			</details>

			<p id="dfc-privacy-note" class="dfc-privacy"></p>

			<div class="dfc-actions">
				<button type="submit" id="dfc-submit-btn" class="dfc-btn dfc-btn--primary">
					<?php p($l->t('Send report')); ?>
				</button>
			</div>
		</form>

		<!-- Success state — swapped in after a real submit. -->
		<section id="dfc-success" class="dfc-success" hidden aria-labelledby="dfc-success-title">
			<h2 id="dfc-success-title"><?php p($l->t('Thank you — your report was sent.')); ?></h2>
			<p class="dfc-success__ref">
				<?php p($l->t('Your reference code:')); ?>
				<strong id="dfc-ref-code"></strong>
			</p>
			<p class="dfc-success__ref" id="dfc-ticket-line" hidden>
				<?php p($l->t('Ticket number:')); ?>
				<strong id="dfc-ticket-number"></strong>
			</p>
			<p id="dfc-success-custom" class="dfc-public-lead"></p>
			<details id="dfc-track-details" class="dfc-contact-opt" hidden>
				<summary><?php p($l->t('Want to track this report?')); ?></summary>
				<p class="dfc-hint"><?php p($l->t('Enter the same e-mail address you used in the report (or any address if you reported anonymously). We will send you a private tracking link.')); ?></p>
				<div class="dfc-field">
					<label for="dfc-track-email"><?php p($l->t('E-mail address')); ?></label>
					<input id="dfc-track-email" type="email" autocomplete="email" maxlength="320">
					<p class="dfc-field-error" id="dfc-track-email-error" role="alert" hidden></p>
				</div>
				<button type="button" id="dfc-track-btn" class="dfc-btn dfc-btn--secondary">
					<?php p($l->t('Send me a tracking link')); ?>
				</button>
				<p id="dfc-track-done" class="dfc-success" role="status" hidden><?php p($l->t('Done — please check your inbox.')); ?></p>
			</details>
			<p class="dfc-hint"><?php p($l->t('Keep your reference code — it identifies this report.')); ?></p>
		</section>

		<footer class="dfc-public-footer">
			<p><?php p($l->t('Powered by DefectCheck')); ?></p>
		</footer>
	</main>
</div>
