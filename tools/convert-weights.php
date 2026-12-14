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

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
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
