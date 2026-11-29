<?php

declare(strict_types=1);

/**
 * DefectCheck transfer manifest — every appconfig key and every dfc_*
 * table classified exactly once
 * (gate: scripts/check-config-transfer-manifest.py).
 *
 * Config lives in appconfig (SettingsService). The access-door lists hold
 * uids/gids — declared with refs so the engine existence-checks and reports
 * them rather than shipping dead allowlists.
 *
 * `license_payload` is the DFC2 wire string: a signed license grant, not a
 * credential — exported inside the encrypted container like any config
 * value (siblings classify their license keys 'plain', e.g. bookingcheck
 * psp/sumup/klarna ids).
 *
 * Tables:
 *   catalog    dfc_forms / dfc_fields — admin-built form definitions; the
 *              product of the builder, meant to move test → prod.
 *   user-data  dfc_reports — submitted reports (anonymous reporter data).
 *              ticket_id / guest_identity_id point at foreign-app rows and
 *              the HMAC ip hash is keyed on this instance's secret — all
 *              three are env_columns (never written on import).
 *   internal   dfc_temp_files — consume-once upload staging with an
 *              instance-bound storage_path; dead on arrival.
 *              dfc_rate_hits — rate-limit buckets, node-local by design.
 *   log        dfc_abuse_log — the abuse journal; a log never transfers.
 */

namespace OCA\DefectCheck\ConfigTransfer;

final class TransferManifest extends AbstractTransferManifest
{
	private const SCHEMA_VERSION = 1;

	public function schemaVersion(): int
	{
		return self::SCHEMA_VERSION;
	}

	/** @return array<string,array> */
	public function keys(): array
	{
		return self::normaliseKeys([
			// ── access door (Settings → Access) ──
			'access_mode' => ['class' => 'plain', 'security' => true, 'section' => 'access'],
			'access_groups' => ['class' => 'plain', 'security' => true,
				'refs' => ['kind' => 'gid_list_json'], 'section' => 'access'],
			'access_users' => ['class' => 'plain', 'security' => true,
				'refs' => ['kind' => 'uid_list_json'], 'section' => 'access'],
			'app_admins' => ['class' => 'plain', 'security' => true,
				'refs' => ['kind' => 'uid_list_json'], 'section' => 'access'],

			// ── license (Settings → License) ──
			'license_payload' => ['class' => 'plain', 'security' => true, 'section' => 'license'],

			// ── spam protection (Settings → Spam protection) ──
			'submit_per_ip_hour' => ['class' => 'plain', 'section' => 'spam'],
			'upload_per_ip_hour' => ['class' => 'plain', 'section' => 'spam'],
			'upload_max_mb' => ['class' => 'plain', 'section' => 'spam'],
			'form_per_ip_hour' => ['class' => 'plain', 'section' => 'spam'],
			'honeypot_field' => ['class' => 'plain', 'security' => true, 'section' => 'spam'],
			'abuse_log_days' => ['class' => 'plain', 'section' => 'spam'],

			// ── map (Settings → Map) ──
			'map_tile_url' => ['class' => 'plain', 'section' => 'map'],
			'map_tile_attribution' => ['class' => 'plain', 'section' => 'map'],
			'map_center_lat' => ['class' => 'plain', 'section' => 'map'],
			'map_center_lng' => ['class' => 'plain', 'section' => 'map'],
			'map_zoom' => ['class' => 'plain', 'section' => 'map'],

			// ── internal bookkeeping — never transferred ──
			// per-install HMAC fallback salt, minted by IpHasher only when the
			// system secret is empty — env-bound, emptied on import.
			'ip_hash_fallback_salt' => 'env',
			'uninstall_repair_pass' => 'internal',
			'upgrade_backup_max_snapshots' => 'internal',
			'upgrade_backup_last_snapshot_id' => 'internal',
			'transfer_receipts' => 'internal',
			'transfer_job_state' => 'internal',
			'transfer_last_import_at' => 'internal',
			// 'defectcheck-upgrade-backup' is an ILockingProvider lock name,
			// not appconfig; snapshot restore rewrites restored keys itself.
		]);
	}

	/** @return array<string,array> */
	public function tables(): array
	{
		return self::normaliseTables([
			// ══ catalog — admin-built form definitions ══
			'dfc_forms' => ['class' => 'catalog', 'strategy' => 'upsert-natural-key',
				'natural_key' => ['slug']],
			'dfc_fields' => ['class' => 'catalog', 'strategy' => 'upsert-natural-key',
				'natural_key' => ['form_id', 'field_key'],
				'fk' => ['form_id' => 'dfc_forms'], 'depends_on' => ['dfc_forms']],

			// ══ user-data — reporter submissions ══
			// ticket_id / guest_identity_id are foreign-app row ids and
			// submit_ip_hash is HMAC-keyed on this instance's secret —
			// all dead bytes on a target: env_columns.
			'dfc_reports' => ['class' => 'user-data', 'strategy' => 'upsert-natural-key',
				'natural_key' => ['reference_code'],
				'fk' => ['form_id' => 'dfc_forms'], 'depends_on' => ['dfc_forms'],
				'env_columns' => ['ticket_id', 'guest_identity_id', 'submit_ip_hash']],

			// ══ runtime state — instance-bound, never transferred ══
			// Consume-once upload staging: storage_path points into this
			// instance's appdata and rows expire — in-flight work items.
			'dfc_temp_files' => ['class' => 'internal'],
			// Rate-limit buckets keyed by bucket_key + hit_at — node-local.
			'dfc_rate_hits' => ['class' => 'internal'],

			// ══ journal — a log, never transferred ══
			'dfc_abuse_log' => ['class' => 'log'],
		]);
	}
}
