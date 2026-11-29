<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * dfc_reports.link_token_hash — hashed bearer token minted at submit and
 * returned once in the submit response. Required to bind a tracking email
 * on anonymous reports (no stored contact email): the reference code is a
 * display identifier, not an authorization credential — anyone who sees
 * it (screenshots, every app admin) must not be able to claim the ticket.
 * Rows that predate the column stay un-linkable for the anonymous path.
 */
class Version001002Date20261129000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('dfc_reports')) {
			$table = $schema->getTable('dfc_reports');
			if (!$table->hasColumn('link_token_hash')) {
				$table->addColumn('link_token_hash', 'string', ['notnull' => false, 'length' => 64]);
			}
		}

		return $schema;
	}
}
