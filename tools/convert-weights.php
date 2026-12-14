<?php

declare(strict_types=1);

/**
 * Convert a downloaded all-MiniLM-L6-v2 checkout into the PHP weight format.
 *
 * Reads model.safetensors, validates it against config.json, and writes
 * weights.bin (raw F32) + weights.php (index) plus the tokenizer/config files.
 * See MinilmPhp\Model\WeightConverter for the format details.
 *
 * Usage:
 *   php tools/convert-weights.php [source-dir] [target-dir]
 *
 *   source-dir   Downloaded checkout (default: models/source/all-MiniLM-L6-v2)
 *   target-dir   Output directory   (default: models/all-minilm-l6-v2)
 *
 * Exit code is 0 on success, 1 on any error (message on stderr).
 */

use MinilmPhp\Model\WeightConverter;

// Composer's vendor/bin proxy sets $_composer_autoload_path when this package
// is installed as a dependency; otherwise use this checkout's own autoloader.
require $GLOBALS['_composer_autoload_path'] ?? dirname(__DIR__) . '/vendor/autoload.php';

// Relative to the current directory, so a project that installed this package
// gets the files in its own models/ folder rather than inside vendor/.
$root = getcwd();
$source = $argv[1] ?? "{$root}/models/source/all-MiniLM-L6-v2";
$target = $argv[2] ?? "{$root}/models/all-minilm-l6-v2";

echo "Converting {$source}\n       -> {$target}\n";
$start = microtime(true);

try {
    // Print one line per tensor as it is written.
    (new WeightConverter(static fn (string $line) => print("{$line}\n")))->convert($source, $target);
} catch (Throwable $e) {
    fwrite(STDERR, "Error: {$e->getMessage()}\n");
    exit(1);
}

printf("Finished in %.2fs\n", microtime(true) - $start);
