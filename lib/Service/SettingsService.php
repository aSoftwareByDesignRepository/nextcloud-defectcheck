<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Exception\ValidationException;
use OCP\IConfig;

/**
 * App settings — access door, abuse thresholds, license payload.
 * All values stored under the 'defectcheck' app namespace.
 */
class SettingsService
{
	public const APP_ID = 'defectcheck';

	private const KEY_ACCESS_MODE = 'access_mode';          // 'open' | 'restricted'
	private const KEY_ACCESS_GROUPS = 'access_groups';      // JSON list<string>
	private const KEY_ACCESS_USERS = 'access_users';        // JSON list<string>
	private const KEY_APP_ADMINS = 'app_admins';            // JSON list<string>
	private const KEY_LICENSE = 'license_payload';          // DFC2 wire string
	private const KEY_SUBMIT_LIMIT = 'submit_per_ip_hour';  // submissions/IP/hour
	private const KEY_UPLOAD_LIMIT = 'upload_per_ip_hour';  // staged files/IP/hour
	private const KEY_UPLOAD_MAX_MB = 'upload_max_mb';
	private const KEY_FORM_LIMIT = 'form_per_ip_hour';      // form GETs/IP/hour
	private const KEY_HONEYPOT_FIELD = 'honeypot_field';    // input name
	private const KEY_RETENTION_DAYS = 'abuse_log_days';
	private const KEY_MAP_TILE_URL = 'map_tile_url';        // https tile template, {z}/{x}/{y}
	private const KEY_MAP_TILE_ATTR = 'map_tile_attribution';
	private const KEY_MAP_CENTER_LAT = 'map_center_lat';
	private const KEY_MAP_CENTER_LNG = 'map_center_lng';
	private const KEY_MAP_ZOOM = 'map_zoom';

	public const DEFAULT_SUBMIT_LIMIT = 10;
	public const DEFAULT_UPLOAD_LIMIT = 30;
	public const DEFAULT_UPLOAD_MAX_MB = 10;
	public const DEFAULT_FORM_LIMIT = 120;
	public const DEFAULT_RETENTION_DAYS = 90;
	public const DEFAULT_MAP_TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
	public const DEFAULT_MAP_TILE_ATTR = '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a>';
	public const DEFAULT_MAP_CENTER_LAT = 51.1657;   // Germany centroid — neutral start
	public const DEFAULT_MAP_CENTER_LNG = 10.4515;
	public const DEFAULT_MAP_ZOOM = 5;

	public function __construct(
		private readonly IConfig $config,
		private readonly \OCP\L10N\IFactory $l10nFactory,
	) {
	}

	public function getAccessMode(): string
	{
		return $this->config->getAppValue(self::APP_ID, self::KEY_ACCESS_MODE, 'open') === 'restricted' ? 'restricted' : 'open';
	}

	/** @return list<string> */
	public function getAccessGroups(): array
	{
		return $this->jsonList(self::KEY_ACCESS_GROUPS);
	}

	/** @return list<string> */
	public function getAccessUsers(): array
	{
		return $this->jsonList(self::KEY_ACCESS_USERS);
	}

	/** @return list<string> */
	public function getAppAdmins(): array
	{
		return $this->jsonList(self::KEY_APP_ADMINS);
	}

	public function getLicensePayload(): string
	{
		return trim($this->config->getAppValue(self::APP_ID, self::KEY_LICENSE, ''));
	}

	public function setLicensePayload(string $payload): void
	{
		$this->config->setAppValue(self::APP_ID, self::KEY_LICENSE, trim($payload));
	}

	public function deleteLicense(): void
	{
		$this->config->deleteAppValue(self::APP_ID, self::KEY_LICENSE);
	}

	public function getSubmitPerIpHour(): int
	{
		return $this->positiveInt(self::KEY_SUBMIT_LIMIT, self::DEFAULT_SUBMIT_LIMIT);
	}

	public function getUploadPerIpHour(): int
	{
		return $this->positiveInt(self::KEY_UPLOAD_LIMIT, self::DEFAULT_UPLOAD_LIMIT);
	}

	public function getUploadMaxMb(): int
	{
		return $this->positiveInt(self::KEY_UPLOAD_MAX_MB, self::DEFAULT_UPLOAD_MAX_MB);
	}

	public function getFormPerIpHour(): int
	{
		return $this->positiveInt(self::KEY_FORM_LIMIT, self::DEFAULT_FORM_LIMIT);
	}

	public function getAbuseLogRetentionDays(): int
	{
		return $this->positiveInt(self::KEY_RETENTION_DAYS, self::DEFAULT_RETENTION_DAYS);
	}

	public function getHoneypotField(): string
	{
		$v = $this->config->getAppValue(self::APP_ID, self::KEY_HONEYPOT_FIELD, 'dfc_website');
		return preg_match('/^[a-z0-9_]{3,32}$/', $v) === 1 ? $v : 'dfc_website';
	}

	public function getMapTileUrl(): string
	{
		$v = trim((string)$this->config->getAppValue(self::APP_ID, self::KEY_MAP_TILE_URL, self::DEFAULT_MAP_TILE_URL));
		return $this->normalizeTileUrl($v) ?? self::DEFAULT_MAP_TILE_URL;
	}

	public function getMapTileAttribution(): string
	{
		$v = trim((string)$this->config->getAppValue(self::APP_ID, self::KEY_MAP_TILE_ATTR, self::DEFAULT_MAP_TILE_ATTR));
		return $this->sanitizeAttribution($v !== '' ? $v : self::DEFAULT_MAP_TILE_ATTR);
	}

	public function getMapCenterLat(): float
	{
		$v = (float)$this->config->getAppValue(self::APP_ID, self::KEY_MAP_CENTER_LAT, (string)self::DEFAULT_MAP_CENTER_LAT);
		return ($v >= -90.0 && $v <= 90.0) ? $v : self::DEFAULT_MAP_CENTER_LAT;
	}

	public function getMapCenterLng(): float
	{
		$v = (float)$this->config->getAppValue(self::APP_ID, self::KEY_MAP_CENTER_LNG, (string)self::DEFAULT_MAP_CENTER_LNG);
		return ($v >= -180.0 && $v <= 180.0) ? $v : self::DEFAULT_MAP_CENTER_LNG;
	}

	public function getMapZoom(): int
	{
		$v = (int)$this->config->getAppValue(self::APP_ID, self::KEY_MAP_ZOOM, (string)self::DEFAULT_MAP_ZOOM);
		return ($v >= 1 && $v <= 19) ? $v : self::DEFAULT_MAP_ZOOM;
	}

	/**
	 * img-src domain for the configured tile template — "{s}.example.com"
	 * becomes "*.example.com". Null when the URL is not parseable https.
	 */
	public function getMapTileImageDomain(): ?string
	{
		$parts = parse_url($this->getMapTileUrl());
		$host = is_array($parts) ? ($parts['host'] ?? null) : null;
		if (!is_string($host) || $host === '') {
			return null;
		}
		$host = str_starts_with($host, '{s}.') ? '*.' . substr($host, 4) : $host;
		$port = is_array($parts) && isset($parts['port']) && is_int($parts['port']) ? $parts['port'] : null;
		return 'https://' . $host . ($port !== null && $port !== 443 ? ':' . $port : '');
	}

	/**
	 * Persist the admin-editable settings. Only keys present in $in are touched.
	 * Validation is intentionally two-phase: every supplied value is normalized
	 * and validated before the first appconfig write, so one invalid field can
	 * never leave a half-saved settings batch behind.
	 * @param array<string,mixed> $in
	 */
	public function save(array $in): void
	{
		$writes = [];
		if (array_key_exists('accessMode', $in)) {
			$writes[self::KEY_ACCESS_MODE] = $in['accessMode'] === 'restricted' ? 'restricted' : 'open';
		}
		foreach ([['accessGroups', self::KEY_ACCESS_GROUPS], ['accessUsers', self::KEY_ACCESS_USERS], ['appAdmins', self::KEY_APP_ADMINS]] as [$k, $key]) {
			if (array_key_exists($k, $in) && is_array($in[$k])) {
				$clean = array_values(array_filter(array_map(static fn ($v) => trim((string)$v), $in[$k]), static fn ($v) => $v !== ''));
				$writes[$key] = json_encode($clean);
			}
		}
		foreach ([
			['submitPerIpHour', self::KEY_SUBMIT_LIMIT],
			['uploadPerIpHour', self::KEY_UPLOAD_LIMIT],
			['uploadMaxMb', self::KEY_UPLOAD_MAX_MB],
			['formPerIpHour', self::KEY_FORM_LIMIT],
			['abuseLogDays', self::KEY_RETENTION_DAYS],
		] as [$k, $key]) {
			if (array_key_exists($k, $in)) {
				$writes[$key] = (string)max(1, (int)$in[$k]);
			}
		}
		if (array_key_exists('honeypotField', $in) && is_string($in['honeypotField']) && preg_match('/^[a-z0-9_]{3,32}$/', $in['honeypotField']) === 1) {
			$writes[self::KEY_HONEYPOT_FIELD] = $in['honeypotField'];
		}

		$l10n = $this->l10nFactory->get(self::APP_ID);
		if (array_key_exists('mapTileUrl', $in)) {
			$v = is_string($in['mapTileUrl']) ? trim($in['mapTileUrl']) : '';
			$normalized = $this->normalizeTileUrl($v);
			if ($normalized === null) {
				throw new ValidationException(['mapTileUrl' => $l10n->t('Enter an HTTPS tile URL containing {z}, {x}, and {y} — for example https://tile.openstreetmap.org/{z}/{x}/{y}.png')]);
			}
			$writes[self::KEY_MAP_TILE_URL] = $normalized;
		}
		if (array_key_exists('mapTileAttribution', $in)) {
			$v = is_string($in['mapTileAttribution']) ? trim($in['mapTileAttribution']) : '';
			$v = $this->sanitizeAttribution($v);
			if ($v === '' || mb_strlen($v) > 500) {
				throw new ValidationException(['mapTileAttribution' => $l10n->t('Attribution is required (max 500 characters).')]);
			}
			$writes[self::KEY_MAP_TILE_ATTR] = $v;
		}
		foreach ([['mapCenterLat', self::KEY_MAP_CENTER_LAT, -90.0, 90.0], ['mapCenterLng', self::KEY_MAP_CENTER_LNG, -180.0, 180.0]] as [$k, $key, $min, $max]) {
			if (array_key_exists($k, $in)) {
				$v = is_numeric($in[$k]) ? (float)$in[$k] : null;
				if ($v === null || $v < $min || $v > $max) {
					throw new ValidationException([$k => $l10n->t('Value out of range (%s to %s).', [(string)$min, (string)$max])]);
				}
				$writes[$key] = (string)$v;
			}
		}
		if (array_key_exists('mapZoom', $in)) {
			$v = is_numeric($in['mapZoom']) ? (int)$in['mapZoom'] : null;
			if ($v === null || $v < 1 || $v > 19) {
				throw new ValidationException(['mapZoom' => $l10n->t('Zoom must be between 1 and 19.')]);
			}
			$writes[self::KEY_MAP_ZOOM] = (string)$v;
		}

		foreach ($writes as $key => $value) {
			$this->config->setAppValue(self::APP_ID, $key, $value);
		}
	}

	/** @return array<string,mixed> */
	public function getAll(): array
	{
		return [
			'accessMode' => $this->getAccessMode(),
			'accessGroups' => $this->getAccessGroups(),
			'accessUsers' => $this->getAccessUsers(),
			'appAdmins' => $this->getAppAdmins(),
			'submitPerIpHour' => $this->getSubmitPerIpHour(),
			'uploadPerIpHour' => $this->getUploadPerIpHour(),
			'uploadMaxMb' => $this->getUploadMaxMb(),
			'formPerIpHour' => $this->getFormPerIpHour(),
			'abuseLogDays' => $this->getAbuseLogRetentionDays(),
			'honeypotField' => $this->getHoneypotField(),
			'mapTileUrl' => $this->getMapTileUrl(),
			'mapTileAttribution' => $this->getMapTileAttribution(),
			'mapCenterLat' => $this->getMapCenterLat(),
			'mapCenterLng' => $this->getMapCenterLng(),
			'mapZoom' => $this->getMapZoom(),
		];
	}

	/** @return list<string> */
	private function jsonList(string $key): array
	{
		$raw = $this->config->getAppValue(self::APP_ID, $key, '[]');
		$decoded = json_decode($raw, true);
		if (!is_array($decoded)) {
			return [];
		}
		return array_values(array_filter(array_map('strval', $decoded), static fn ($v) => $v !== ''));
	}

	private function positiveInt(string $key, int $default): int
	{
		$v = $this->config->getAppValue(self::APP_ID, $key, '');
		if ($v === '' || !is_numeric($v)) {
			return $default;
		}
		$i = (int)$v;
		return $i > 0 ? $i : $default;
	}

	/**
	 * Validate and normalize an XYZ raster tile template. This value is
	 * exposed to anonymous public-form visitors and also drives the page CSP,
	 * so credentials, malformed hosts, fragments and non-XYZ templates are
	 * rejected instead of being silently persisted.
	 */
	private function normalizeTileUrl(string $url): ?string
	{
		if ($url === '' || mb_strlen($url) > 2048 || preg_match('/\s/', $url) === 1) {
			return null;
		}
		if (!str_starts_with($url, 'https://') || str_contains($url, '#')) {
			return null;
		}
		foreach (['{z}', '{x}', '{y}'] as $required) {
			if (!str_contains($url, $required)) {
				return null;
			}
		}
		$parts = parse_url($url);
		if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
			return null;
		}
		$host = strtolower((string)($parts['host'] ?? ''));
		$port = $parts['port'] ?? null;
		if ($host === '' || !$this->validTileHost($host) || ($port !== null && (!is_int($port) || $port < 1 || $port > 65535))) {
			return null;
		}
		$host = $this->canonicalOsmHost($host);
		$out = 'https://' . $host;
		if (is_int($port) && $port !== 443) {
			$out .= ':' . $port;
		}
		$out .= (string)($parts['path'] ?? '');
		if (isset($parts['query']) && $parts['query'] !== '') {
			$out .= '?' . $parts['query'];
		}
		return $out;
	}

	private function validTileHost(string $host): bool
	{
		// Leaflet's subdomain placeholder is supported only as the leading
		// label; that is also the single shape the CSP wildcard can represent.
		$validate = $host;
		if (str_starts_with($validate, '{s}.')) {
			$validate = 'a' . substr($validate, 3);
		} elseif (str_contains($validate, '{') || str_contains($validate, '}')) {
			return false;
		}
		if (preg_match('/^\[(.+)\]$/', $validate, $m) === 1) {
			return filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
		}
		if (filter_var($validate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
			return true;
		}
		if (!preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/', $validate) || strlen($validate) > 253) {
			return false;
		}
		foreach (explode('.', $validate) as $label) {
			if ($label === '' || strlen($label) > 63 || preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $label) !== 1) {
				return false;
			}
		}
		return true;
	}

	private function canonicalOsmHost(string $host): string
	{
		$aliases = [
			'{s}.tile.openstreetmap.org',
			'a.tile.openstreetmap.org',
			'b.tile.openstreetmap.org',
			'c.tile.openstreetmap.org',
			'tile.osm.org',
			'{s}.tile.osm.org',
			'a.tile.osm.org',
			'b.tile.osm.org',
			'c.tile.osm.org',
		];
		return in_array($host, $aliases, true) ? 'tile.openstreetmap.org' : $host;
	}

	/**
	 * The tile attribution is the sole HTML channel on the public report
	 * form — Leaflet renders it via innerHTML for anonymous visitors, so
	 * any stored markup would be a stored-injection surface. The value is
	 * rebuilt from parsed nodes: http(s) anchors and inline emphasis pass,
	 * every other tag loses its markup (text is kept). Anchors are
	 * re-emitted from scratch so no attribute survives besides a
	 * scheme-checked href.
	 */
	private function sanitizeAttribution(string $html): string
	{
		$prev = libxml_use_internal_errors(true);
		$doc = new \DOMDocument('1.0', 'UTF-8');
		$doc->loadHTML('<?xml encoding="UTF-8"?>' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		$out = '';
		foreach ($doc->childNodes as $node) {
			$out .= $this->attributionNode($node);
		}
		return trim($out);
	}

	private function attributionNode(\DOMNode $node): string
	{
		if ($node instanceof \DOMText) {
			return htmlspecialchars($node->data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		}
		if (!$node instanceof \DOMElement) {
			return '';
		}
		$inner = '';
		foreach ($node->childNodes as $child) {
			$inner .= $this->attributionNode($child);
		}
		$tag = strtolower($node->tagName);
		if ($tag === 'a') {
			$href = $node->getAttribute('href');
			if (is_string($href) && preg_match('/^https?:\/\/\S+$/i', $href) === 1) {
				return '<a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
					. '" target="_blank" rel="noopener noreferrer">' . $inner . '</a>';
			}
			return $inner === '' ? '' : ' ' . $inner . ' ';
		}
		if ($tag === 'br') {
			return '<br>';
		}
		if (in_array($tag, ['b', 'i', 'em', 'strong', 'small'], true)) {
			return '<' . $tag . '>' . $inner . '</' . $tag . '>';
		}
		// Dropped element: pad so surviving text never visually merges with
		// neighbouring fragments (the parser discards inter-element
		// whitespace-only text nodes).
		return $inner === '' ? '' : ' ' . $inner . ' ';
	}
}
