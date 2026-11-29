<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Alexander Mäule <info@software-by-design.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DefectCheck\Listener;

use OCA\DefectCheck\Service\SettingsService;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;

/**
 * Allow the configured raster tile domain for the map pin picker and the
 * settings preview (vendored Leaflet).
 *
 * Tiles are loaded as images only — no third-party scripts or connect-src.
 *
 * @template-implements IEventListener<AddContentSecurityPolicyEvent>
 */
final class CSPListener implements IEventListener
{
	public function __construct(
		private readonly SettingsService $settings,
	) {
	}

	public function handle(Event $event): void
	{
		if (!($event instanceof AddContentSecurityPolicyEvent)) {
			return;
		}

		$domain = $this->settings->getMapTileImageDomain();
		if ($domain === null) {
			return;
		}
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedImageDomain($domain);
		$event->addPolicy($csp);
	}
}
