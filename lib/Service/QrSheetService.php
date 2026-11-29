<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use splitbrain\phpQRCode\QRCode;

/**
 * Printable QR for public report forms — same-origin inline SVG only,
 * never a third-party QR API (the form URL must not leave the instance).
 * Error-correction level M per spec (tourcheck precedent).
 */
final class QrSheetService
{
	public function svg(string $payload): string
	{
		return QRCode::svg($payload, ['s' => 'qrm']);
	}
}
