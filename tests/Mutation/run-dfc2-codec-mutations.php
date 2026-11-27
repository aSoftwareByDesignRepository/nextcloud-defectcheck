<?php

declare(strict_types=1);

/**
 * Mutation gauntlet for Dfc2Codec — the license trust boundary. Mutants
 * here would accept forged, foreign-product, or tampered license keys.
 */

$appRoot = dirname(__DIR__, 2);
$appId = basename($appRoot);
$workspaceRoot = dirname($appRoot, 2);
$source = $appRoot . '/lib/License/Dfc2Codec.php';
$backup = $source . '.mutation-bak';
$orig = (string) file_get_contents($source);

function run_unit_tests(string $appRoot, string $workspaceRoot, string $appId): int
{
	$filter = 'Dfc2CodecTest';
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
	fwrite(STDERR, "Missing Dfc2Codec.php\n");
	exit(1);
}

echo "== baseline Dfc2CodecTest ==\n";
if (run_unit_tests($appRoot, $workspaceRoot, $appId) !== 0) {
	fwrite(STDERR, "Baseline tests must pass before mutation run\n");
	exit(1);
}

$mutations = [
	'skip_signature_verify' => [
		'from' => 'if (!sodium_crypto_sign_verify_detached($signature, $payloadBytes, VendorPublicKey::bytes())) {',
		'to' => 'if (false && !sodium_crypto_sign_verify_detached($signature, $payloadBytes, VendorPublicKey::bytes())) {',
	],
	'drop_product_check' => [
		'from' => "if ((\$payload['product'] ?? null) !== 'defectcheck') {",
		'to' => "if (false && (\$payload['product'] ?? null) !== 'defectcheck') {",
	],
	'drop_canonical_recheck' => [
		'from' => 'if (!hash_equals(self::canonicalJson($payload), $payloadBytes)) {',
		'to' => 'if (false && !hash_equals(self::canonicalJson($payload), $payloadBytes)) {',
	],
	'wrong_prefix_accepted' => [
		'from' => "if (count(\$parts) !== 3 || \$parts[0] !== self::FORMAT) {",
		'to' => "if (count(\$parts) !== 3) {",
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

echo "\nAll Dfc2Codec mutations killed.\n";
exit(0);
