<?php

declare(strict_types=1);

/**
 * Mutation gauntlet for AnswerValidator — the single trust boundary where
 * anonymous reporter input becomes normalized answers. A surviving mutant
 * here is a security hole (required-bypass, option-whitelist bypass,
 * injection into staged-attachment references, unbounded text).
 *
 *   php tests/Mutation/run-answer-validator-mutations.php
 */

$appRoot = dirname(__DIR__, 2);
$appId = basename($appRoot);
$workspaceRoot = dirname($appRoot, 2);
$source = $appRoot . '/lib/Service/AnswerValidator.php';
$backup = $source . '.mutation-bak';
$orig = (string) file_get_contents($source);

function run_unit_tests(string $appRoot, string $workspaceRoot, string $appId): int
{
	$filter = 'AnswerValidatorTest';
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
	fwrite(STDERR, "Missing AnswerValidator.php\n");
	exit(1);
}

echo "== baseline AnswerValidatorTest ==\n";
if (run_unit_tests($appRoot, $workspaceRoot, $appId) !== 0) {
	fwrite(STDERR, "Baseline tests must pass before mutation run\n");
	exit(1);
}

$mutations = [
	'required_check_disabled' => [
		'from' => 'if ($field->getRequired() && $this->isEmpty($field->getType(), $value)) {',
		'to' => 'if (false && $field->getRequired() && $this->isEmpty($field->getType(), $value)) {',
	],
	'option_whitelist_bypass' => [
		'from' => 'if (!is_string($raw) || !in_array($raw, $options, true)) {',
		'to' => 'if (false && (!is_string($raw) || !in_array($raw, $options, true))) {',
	],
	'email_validation_bypass' => [
		'from' => 'if ($v !== \'\' && filter_var($v, FILTER_VALIDATE_EMAIL) === false) {',
		'to' => 'if (false && $v !== \'\' && filter_var($v, FILTER_VALIDATE_EMAIL) === false) {',
	],
	'widen_text_cap' => [
		'from' => 'private const MAX_TEXT = 500;',
		'to' => 'private const MAX_TEXT = 5000;',
	],
	'lat_bounds_widened' => [
		'from' => 'if ($flat < -90 || $flat > 90 || $flng < -180 || $flng > 180) {',
		'to' => 'if ($flat < -900 || $flat > 900 || $flng < -1800 || $flng > 1800) {',
	],
	'tempid_format_weakened' => [
		'from' => "if (!is_string(\$v) || !preg_match('/^[A-Za-z0-9_-]{16,64}\$/', \$v)) {",
		'to' => "if (!is_string(\$v) || !preg_match('/^.{1,512}\$/', \$v)) {",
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
	$code = run_unit_tests($appRoot, $workspaceRoot, $appId);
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

echo "\nAll AnswerValidator mutations killed.\n";
exit(0);
