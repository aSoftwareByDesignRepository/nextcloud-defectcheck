<?php

declare(strict_types=1);

/**
 * Mutation gauntlet for SubmissionService — the staged-attachment consume
 * list. A surviving mutant here means non-photo answers leak into
 * attachment resolution (the 2026-12-02 multiselect 400 bug) or photo
 * tempIds get collected from the wrong fields.
 *
 * Coverage is the real pipeline test — SubmissionPipelineTest (integration,
 * runs inside the nextcloud container).
 *
 *   php tests/Mutation/run-submission-service-mutations.php
 */

$appRoot = dirname(__DIR__, 2);
$appId = basename($appRoot);
$workspaceRoot = dirname($appRoot, 2);
$source = $appRoot . '/lib/Service/SubmissionService.php';
$backup = $source . '.mutation-bak';
$orig = (string) file_get_contents($source);

function run_pipeline_tests(string $appRoot, string $workspaceRoot, string $appId): int
{
	$filter = 'SubmissionPipelineTest';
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
	fwrite(STDERR, "Missing SubmissionService.php\n");
	exit(1);
}

echo "== baseline SubmissionPipelineTest ==\n";
if (run_pipeline_tests($appRoot, $workspaceRoot, $appId) !== 0) {
	fwrite(STDERR, "Baseline tests must pass before mutation run\n");
	exit(1);
}

$mutations = [
	// The shipped bug: every array-of-strings answer treated as photo tempIds.
	'any_array_answer_consumed_as_tempids' => [
		'from' => "if (!isset(\$photoKeys[\$key])) {\n\t\t\t\tcontinue;\n\t\t\t}",
		'to' => "if (false && !isset(\$photoKeys[\$key])) {\n\t\t\t\tcontinue;\n\t\t\t}",
	],
	// Wrong-field collection: photoKeys inverted means every NON-photo
	// field (multiselect, textarea-wrapped-to-array) feeds the consume list.
	'photo_key_map_inverted' => [
		'from' => 'if ($f->getType() === FieldTypeRegistry::PHOTO) {',
		'to' => 'if ($f->getType() !== FieldTypeRegistry::PHOTO) {',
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
	$code = run_pipeline_tests($appRoot, $workspaceRoot, $appId);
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

echo "\nAll SubmissionService mutations killed.\n";
exit(0);
