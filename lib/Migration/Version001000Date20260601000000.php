<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Initial DefectCheck schema.
 *
 * Tables (logical names; oc_ prefix added by the platform):
 *   dfc_forms      — admin-defined report forms
 *   dfc_fields     — field definitions per form
 *   dfc_reports    — submitted reports ↔ ticketcheck ticket map
 *   dfc_temp_files — staged reporter attachments (TTL, consume-once)
 *   dfc_abuse_log  — abuse/rate-limit event log
 *   dfc_rate_hits  — sliding-window rate-limit counters
 *
 * Upgrade-path hygiene: keep this class self-contained — never reference
 * constants or members introduced later (occ upgrade replays every version).
 */
class Version001000Date20260601000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('dfc_forms')) {
			$table = $schema->createTable('dfc_forms');
			$table->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('slug', 'string', ['notnull' => true, 'length' => 64]);
			$table->addColumn('title_i18n', 'text', ['notnull' => true]);
			$table->addColumn('description_i18n', 'text', ['notnull' => false]);
			$table->addColumn('privacy_i18n', 'text', ['notnull' => false]);
			$table->addColumn('success_i18n', 'text', ['notnull' => false]);
			$table->addColumn('category_id', 'bigint', ['notnull' => true, 'unsigned' => true, 'default' => 0]);
			$table->addColumn('default_priority', 'string', ['notnull' => true, 'length' => 16, 'default' => 'normal']);
			$table->addColumn('schema_version', 'integer', ['notnull' => true, 'default' => 1]);
			$table->addColumn('is_published', 'boolean', ['notnull' => false, 'default' => false]);
			$table->addColumn('is_enabled', 'boolean', ['notnull' => false, 'default' => true]);
			$table->addColumn('contact_allowed', 'boolean', ['notnull' => false, 'default' => true]);
			$table->addColumn('attachments_allowed', 'boolean', ['notnull' => false, 'default' => true]);
			$table->addColumn('location_allowed', 'boolean', ['notnull' => false, 'default' => false]);
			$table->addColumn('created_at', 'bigint', ['notnull' => true, 'unsigned' => true, 'default' => 0]);
			$table->addColumn('updated_at', 'bigint', ['notnull' => true, 'unsigned' => true, 'default' => 0]);
			$table->setPrimaryKey(['id'], 'dfc_forms_pk');
			$table->addUniqueIndex(['slug'], 'dfc_forms_slug');
			$table->addIndex(['is_published', 'is_enabled'], 'dfc_forms_pub');
		}

		if (!$schema->hasTable('dfc_fields')) {
			$table = $schema->createTable('dfc_fields');
			$table->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('form_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('field_key', 'string', ['notnull' => true, 'length' => 64]);
			$table->addColumn('type', 'string', ['notnull' => true, 'length' => 32]);
			$table->addColumn('label_i18n', 'text', ['notnull' => true]);
			$table->addColumn('help_i18n', 'text', ['notnull' => false]);
			$table->addColumn('placeholder_i18n', 'text', ['notnull' => false]);
			$table->addColumn('options_i18n', 'text', ['notnull' => false]);
			$table->addColumn('required', 'boolean', ['notnull' => false, 'default' => false]);
			$table->addColumn('sort_order', 'integer', ['notnull' => true, 'default' => 0]);
			$table->addColumn('config_json', 'text', ['notnull' => false]);
			$table->setPrimaryKey(['id'], 'dfc_fields_pk');
			$table->addIndex(['form_id', 'sort_order'], 'dfc_fields_form');
			$table->addUniqueIndex(['form_id', 'field_key'], 'dfc_fields_key');
		}

		if (!$schema->hasTable('dfc_reports')) {
			$table = $schema->createTable('dfc_reports');
			$table->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('form_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('reference_code', 'string', ['notnull' => true, 'length' => 32]);
			$table->addColumn('idempotency_key', 'string', ['notnull' => true, 'length' => 64]);
			$table->addColumn('ticket_id', 'bigint', ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('schema_version', 'integer', ['notnull' => true]);
			$table->addColumn('answers_json', 'text', ['notnull' => true]);
			$table->addColumn('contact_email_hash', 'string', ['notnull' => false, 'length' => 64]);
			$table->addColumn('guest_identity_id', 'bigint', ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('tracking_opt_in', 'boolean', ['notnull' => false, 'default' => false]);
			$table->addColumn('attachment_count', 'integer', ['notnull' => true, 'default' => 0]);
			$table->addColumn('submit_ip_hash', 'string', ['notnull' => false, 'length' => 64]);
			$table->addColumn('created_at', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$table->setPrimaryKey(['id'], 'dfc_reports_pk');
			$table->addUniqueIndex(['reference_code'], 'dfc_reports_ref');
			$table->addUniqueIndex(['form_id', 'idempotency_key'], 'dfc_reports_idem');
			$table->addIndex(['form_id', 'created_at'], 'dfc_reports_form');
			$table->addIndex(['ticket_id'], 'dfc_reports_ticket');
		}

		if (!$schema->hasTable('dfc_temp_files')) {
			$table = $schema->createTable('dfc_temp_files');
			$table->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('form_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('temp_id', 'string', ['notnull' => true, 'length' => 64]);
			$table->addColumn('upload_token_hash', 'string', ['notnull' => true, 'length' => 64]);
			$table->addColumn('field_key', 'string', ['notnull' => false, 'length' => 64]);
			$table->addColumn('file_name', 'string', ['notnull' => true, 'length' => 255]);
			$table->addColumn('mime_type', 'string', ['notnull' => true, 'length' => 127]);
			$table->addColumn('file_size', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('storage_path', 'string', ['notnull' => true, 'length' => 512]);
			$table->addColumn('upload_ip_hash', 'string', ['notnull' => false, 'length' => 64]);
			$table->addColumn('consumed_at', 'bigint', ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('report_id', 'bigint', ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('expires_at', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('created_at', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$table->setPrimaryKey(['id'], 'dfc_tmpfiles_pk');
			$table->addUniqueIndex(['temp_id'], 'dfc_tmpfiles_tid');
			$table->addIndex(['expires_at'], 'dfc_tmpfiles_exp');
			$table->addIndex(['upload_ip_hash', 'created_at'], 'dfc_tmpfiles_ip');
		}

		if (!$schema->hasTable('dfc_abuse_log')) {
			$table = $schema->createTable('dfc_abuse_log');
			$table->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('form_id', 'bigint', ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('event_type', 'string', ['notnull' => true, 'length' => 32]);
			$table->addColumn('ip_hash', 'string', ['notnull' => false, 'length' => 64]);
			$table->addColumn('detail_json', 'text', ['notnull' => false]);
			$table->addColumn('created_at', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$table->setPrimaryKey(['id'], 'dfc_abuse_pk');
			$table->addIndex(['created_at'], 'dfc_abuse_time');
			$table->addIndex(['event_type', 'created_at'], 'dfc_abuse_type');
		}

		if (!$schema->hasTable('dfc_rate_hits')) {
			$table = $schema->createTable('dfc_rate_hits');
			$table->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('bucket_key', 'string', ['notnull' => true, 'length' => 128]);
			$table->addColumn('hit_at', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$table->setPrimaryKey(['id'], 'dfc_rate_pk');
			$table->addIndex(['bucket_key', 'hit_at'], 'dfc_rate_bucket');
			$table->addIndex(['hit_at'], 'dfc_rate_time');
		}

		return $schema;
	}
}
