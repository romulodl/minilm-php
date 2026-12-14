<?php

declare(strict_types=1);

/**
 * Run the six-layer encoder on text and report tokens, timing and output.
 *
 * Usage:
 *   php tools/encode.php "Some text" ["More text" ...]
 *   php tools/encode.php --bench [tokens=16]     time forward passes of a given length
 *
 * Add JIT for ~6× speed:
 *   php -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M tools/encode.php ...
 */

use MinilmPhp\Layers\Encoder;
use MinilmPhp\Model\ModelLoader;
use MinilmPhp\Tokenizer\Tokenizer;

require dirname(__DIR__) . '/vendor/autoload.php';

ini_set('memory_limit', '1G');
$dir = dirname(__DIR__) . '/models/all-minilm-l6-v2';
$args = array_slice($argv, 1);
if ($args === []) {
    fwrite(STDERR, "Usage: php tools/encode.php \"text\" [...] | --bench [tokens]\n");
    exit(1);
}

$jit = function_exists('opcache_get_status') && (opcache_get_status(false)['jit']['on'] ?? false);
$start = microtime(true);
$encoder = Encoder::fromLoader(ModelLoader::load($dir));
$tokenizer = Tokenizer::fromDirectory($dir);
printf("PHP %s, JIT %s | model loaded in %.2f s, %.0f MB\n\n", PHP_VERSION, $jit ? 'ON' : 'off', microtime(true) - $start, memory_get_usage() / 1048576);

if ($args[0] === '--bench') {
    // Repeat a 4-token phrase to the requested length, then time 3 runs after a warm-up.
    $tokens = max(3, (int) ($args[1] ?? 16));
    $ids = array_slice(array_merge([101], ...array_fill(0, 128, [1996, 4248, 2829, 4419])), 0, $tokens - 1);
    $ids[] = 102;
    $encoder->forward($ids);
    $times = [];
    for ($r = 0; $r < 3; $r++) {
        $t = microtime(true);
        $encoder->forward($ids);
        $times[] = microtime(true) - $t;
    }
    printf("forward pass, %d tokens: best %.0f ms, mean %.0f ms\n", $tokens, min($times) * 1000, array_sum($times) / 3 * 1000);
    exit(0);
}

foreach ($args as $text) {
    $enc = $tokenizer->encode($text);
    $t = microtime(true);
    $hidden = $encoder->encode($enc);
    $ms = (microtime(true) - $t) * 1000;

    // Mean-pool and normalise for a preview of the sentence embedding (packaged in Stage 05).
    $mean = array_fill(0, $hidden->cols, 0.0);
    foreach ($hidden->data as $row) {
        foreach ($row as $k => $v) {
            $mean[$k] += $v / $hidden->rows;
        }
    }
    $norm = sqrt(array_sum(array_map(static fn ($v) => $v * $v, $mean)));

    echo json_encode($text, JSON_UNESCAPED_UNICODE), "\n";
    printf("  tokens (%d): %s\n", $enc->length(), implode(' ', $enc->tokens));
    printf("  hidden states: [%d, %d] in %.0f ms\n", $hidden->rows, $hidden->cols, $ms);
    printf("  [CLS] state, first 6: %s\n", implode(' ', array_map(static fn ($v) => sprintf('%+.4f', $v), array_slice($hidden->row(0), 0, 6))));
    printf("  mean-pooled + normalised, first 6: %s\n\n", implode(' ', array_map(static fn ($v) => sprintf('%+.4f', $v / $norm), array_slice($mean, 0, 6))));
}
