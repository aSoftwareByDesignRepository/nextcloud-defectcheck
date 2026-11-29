<?php

declare(strict_types=1);

/**
 * Mutation gauntlet for ReportConsolidationService — the geo-map spec's
 * read-side SSoT. A surviving mutant here means falsy coordinates drop
 * real pins, the pin cap leaks, forged `unlinked` filters apply without
 * ticketcheck, or summary lines leak reporter contact fields.
 *
 * Coverage is ReportConsolidationServiceTest (unit suite; the runner
 * prefers the in-container phpunit when available).
 *
 *   php tests/Mutation/run-report-consolidation-mutations.php
 */

$appRoot = dirname(__DIR__, 2);
$appId = basename($appRoot);
$workspaceRoot = dirname($appRoot, 2);
$source = $appRoot . '/lib/Service/ReportConsolidationService.php';
$backup = $source . '.mutation-bak';
$orig = (string) file_get_contents($source);

function run_consolidation_tests(string $appRoot, string $workspaceRoot, string $appId): int
{
	$filter = 'ReportConsolidationServiceTest';
	$inside = is_file('/var/www/html/lib/base.php');
	if ($inside) {
		$phpunit = is_file($appRoot . '/vendor/bin/phpunit')
			? $appRoot . '/vendor/bin/phpunit'
			: 'phpunit';
		$cmd = 'php -d opcache.enable_cli=0 -d opcache.enable=0 '
			. escapeshellarg($phpunit)
			. ' -c ' . escapeshellarg($appRoot . '/phpunit.xml')
			. ' --do-not-cache-result'
			. ' --filter ' . escapeshellarg($filter);
	} else {
		$cmd = 'docker compose -f ' . escapeshellarg($workspaceRoot . '/docker-compose.yml')
			. ' exec -u www-data -T nextcloud php -d opcache.enable_cli=0 -d opcache.enable=0 '
			. '/var/www/html/custom_apps/' . $appId . '/vendor/bin/phpunit '
			. '-c /var/www/html/custom_apps/' . $appId . '/phpunit.xml '
			. '--do-not-cache-result '
			. '--filter ' . escapeshellarg($filter);
	}
	passthru($cmd, $code);

	return (int)$code;
}

function restore(string $source, string $backup): void
{
	if (is_file($backup)) {
		file_put_contents($source, (string) file_get_contents($backup));
		unlink($backup);
	}
}

if (!is_file($source)) {
	fwrite(STDERR, "Missing ReportConsolidationService.php\n");
	exit(1);
}

echo "== baseline ReportConsolidationServiceTest ==\n";
if (run_consolidation_tests($appRoot, $workspaceRoot, $appId) !== 0) {
	fwrite(STDERR, "Baseline tests must pass before mutation run\n");
	exit(1);
}

$mutations = [
	// Spec-named candidate: null-vs-falsy. empty(0.0) is true → a Gulf of
	// Guinea pin at lat=0 is silently dropped.
	'coord_null_becomes_falsy_check' => [
		'from' => 'if (!is_numeric($lat) || !is_numeric($lng)) {',
		'to' => 'if (empty($lat) || !is_numeric($lng)) {',
	],
	// Spec-named candidate: cap off-by-one lets pin 501 through.
	'pin_cap_off_by_one' => [
		'from' => 'if (count($pins) < self::PIN_CAP) {',
		'to' => 'if (count($pins) <= self::PIN_CAP) {',
	],
	// Dropping the range check pins coordinates the map cannot render.
	'coordinate_range_check_removed' => [
		'from' => 'if ($flat < -90.0 || $flat > 90.0 || $flng < -180.0 || $flng > 180.0) {',
		'to' => 'if (false) {',
	],
	// unlinked must be null (absent ticketcheck), not a misleading zero.
	'unlinked_null_becomes_count' => [
		'from' => "'unlinked' => \$linkedMeaningful ? \$unlinkedCount : null,",
		'to' => "'unlinked' => \$unlinkedCount,",
	],
	// Forged unlinked=true must be ignored when ticketcheck is absent —
	// otherwise every row reads as unlinked noise.
	'forged_unlinked_honored_without_ticketcheck' => [
		'from' => '$unlinked = $unlinked && $linkedMeaningful;',
		'to' => '',
	],
	// Inverting the contact-key guard turns reporter identity (email,
	// name, phone) into the list summary — a privacy regression.
	'contact_key_guard_inverted' => [
		'from' => '&& preg_match(self::CONTACT_KEY_PATTERN, $key) !== 1) {',
		'to' => '&& preg_match(self::CONTACT_KEY_PATTERN, $key) === 1) {',
	],
	// Truncation off-by-one exceeds the 120-char summary budget.
	'summary_truncation_off_by_one' => [
		'from' => 'return mb_substr($v, 0, self::SUMMARY_MAX - 1) . \'…\';',
		'to' => 'return mb_substr($v, 0, self::SUMMARY_MAX) . \'…\';',
	],
	// Category filter removed → pins no longer follow the shared filter
	// state (stats must stay unfiltered — that part is intentional).
	'category_filter_removed' => [
		'from' => 'if ($category !== null && $category !== \'\' && $wire !== $category) {',
		'to' => 'if (false) {',
	],
	// Case-insensitive ref resolution dropped → ?ref= deep links break on
	// differently-cased codes (copy/paste, QR scans).
	'by_ref_case_sensitive' => [
		'from' => '$normalized = strtolower(preg_replace(\'/[^a-zA-Z0-9]/\', \'\', $ref) ?? \'\');',
		'to' => '$normalized = (string)(preg_replace(\'/[^a-zA-Z0-9]/\', \'\', $ref) ?? \'\');',
	],
];

$failedToKill = [];
foreach ($mutations as $name => $pair) {
	echo "\n== mutation: {$name} ==\n";
	$original = file_get_contents($source);
	if ($original === false) {
		fwrite(STDERR, "Cannot read source\n");
		exit(1);
	}
	if (!str_contains($original, $pair['from'])) {
		fwrite(STDERR, "Mutation anchor not found for {$name}\n");
		$failedToKill[] = $name . ' (anchor missing)';
		continue;
	}
	file_put_contents($backup, $original);
	$mutated = str_replace($pair['from'], $pair['to'], $original);
	if ($mutated === $original) {
		fwrite(STDERR, "Mutation replace had no effect for {$name}\n");
		$failedToKill[] = $name . ' (no effect)';
		restore($source, $backup);
		continue;
	}
	if (file_put_contents($source, $mutated) === false) {
		fwrite(STDERR, "Cannot write mutated source for {$name}\n");
		$failedToKill[] = $name . ' (write failed)';
		restore($source, $backup);
		continue;
	}
	$code = run_consolidation_tests($appRoot, $workspaceRoot, $appId);
	restore($source, $backup);
	if ($code === 0) {
		$failedToKill[] = $name;
		echo "MUTATION SURVIVED: {$name}\n";
	} else {
		echo "killed {$name}\n";
	}
}

restore($source, $backup);
if ((string) file_get_contents($source) !== $orig) {
	file_put_contents($source, $orig);
}

if ($failedToKill !== []) {
	fwrite(STDERR, "Mutations not killed: " . implode(', ', $failedToKill) . "\n");
	exit(1);
}

echo "\nAll ReportConsolidationService mutations killed.\n";
