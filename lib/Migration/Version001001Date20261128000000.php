<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * dfc_reports.ticket_number — the human ticket number ('HD-2026-…') the
 * ticketcheck facade returns on create. Persisted so the submit replay
 * and the tracking link can return it instead of a dead null.
 */
class Version001001Date20261128000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('dfc_reports')) {
			$table = $schema->getTable('dfc_reports');
			if (!$table->hasColumn('ticket_number')) {
				$table->addColumn('ticket_number', 'string', ['notnull' => false, 'length' => 64]);
			}
		}

		return $schema;
	}
}
