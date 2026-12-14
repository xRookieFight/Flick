<?php

declare(strict_types=1);

// Flick runs inside AquaRelay, so its classes (BedrockProtocol, NBT, ...) come from a local checkout
$aquaRelay = getenv('AQUARELAY_PATH') ?: dirname(__DIR__, 3) . '/AquaRelay';
if (!is_file($aquaRelay . '/vendor/autoload.php')) {
	fwrite(STDERR, "AquaRelay not found at $aquaRelay, set AQUARELAY_PATH\n");
	exit(1);
}
require dirname(__DIR__) . '/vendor/autoload.php';
$loader = require $aquaRelay . '/vendor/autoload.php';
// AquaRelay ships its own PHPUnit, ours has to win
$loader->unregister();
$loader->register(false);
