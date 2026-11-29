<?php
/**
 * Printable QR sheet for a published defectcheck form (spec US-007).
 * Blank-rendered — standalone document, media-print stylesheet, no app
 * chrome. The QR is an inline SVG (same-origin; scalable to any print
 * size, rendered ≥512px wide).
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
declare(strict_types=1);

$qrSvg = (string)($_['qrSvg'] ?? '');
?>
<!DOCTYPE html>
<html lang="<?php p(str_replace('_', '-', $l->getLanguageCode())); ?>">
<head>
	<meta charset="utf-8">
	<title><?php p($_['title']); ?> — <?php p($l->t('DefectCheck')); ?></title>
	<style>
		* { box-sizing: border-box; }
		html, body { margin: 0; padding: 0; }
		body {
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
			color: #111;
			background: #fff;
			display: flex;
			justify-content: center;
			padding: 32px;
		}
		.dfc-sheet { max-width: 720px; width: 100%; text-align: center; }
		.dfc-sheet__qr { width: 512px; height: 512px; margin: 24px auto; }
		.dfc-sheet__qr svg { width: 100%; height: 100%; display: block; }
		.dfc-sheet__title { font-size: 28px; margin: 0 0 8px; }
		.dfc-sheet__url { font-size: 14px; word-break: break-all; font-family: monospace; }
		.dfc-sheet__hint { font-size: 16px; margin-top: 16px; }
		@media print {
			body { padding: 0; }
		}
	</style>
</head>
<body>
	<main class="dfc-sheet">
		<h1 class="dfc-sheet__title"><?php p($_['title']); ?></h1>
		<div class="dfc-sheet__qr" role="img" aria-label="<?php p($l->t('QR code linking to the report form')); ?>">
			<?php print_unescaped($qrSvg); ?>
		</div>
		<p class="dfc-sheet__hint"><?php p($l->t('Scan the code with your phone camera to open the report form.')); ?></p>
		<p class="dfc-sheet__url"><?php p($_['publicUrl']); ?></p>
	</main>
</body>
</html>
