<?php

declare(strict_types=1);

/**
 * Accuracy and performance report: PHP MiniLM versus the original Python model.
 *
 *   1. Published similarities (tests/fixtures/published-similarities.json): always.
 *   2. Reference embeddings, dimension by dimension
 *      (tests/fixtures/reference-embeddings.json): when generated.
 *   3. Timing of single embeddings at typical lengths.
 *
 * Usage:  composer accuracy      (runs with JIT)
 *         php tools/accuracy-report.php
 */

use MinilmPhp\Model\MiniLM;
use MinilmPhp\Tasks\Embeddings;
use MinilmPhp\Tasks\Similarity;
use MinilmPhp\Tensor\Vector;

require dirname(__DIR__) . '/vendor/autoload.php';

ini_set('memory_limit', '1G');
$root = dirname(__DIR__);
$jit = function_exists('opcache_get_status') && (opcache_get_status(false)['jit']['on'] ?? false);

$start = microtime(true);
$model = MiniLM::load("{$root}/models/all-minilm-l6-v2");
$embeddings = new Embeddings($model);
printf("MiniLM-PHP accuracy report | PHP %s, JIT %s | load %.2f s, %.0f MB\n", PHP_VERSION, $jit ? 'ON' : 'off', microtime(true) - $start, memory_get_usage() / 1048576);

// 1. Published similarities.
$fixture = json_decode((string) file_get_contents("{$root}/tests/fixtures/published-similarities.json"), true, 512, JSON_THROW_ON_ERROR);
echo "\n1. Published similarities (original model, 4 decimals)\n\n";
printf("   %-28s %-34s %9s %10s %8s\n", 'text A', 'text B', 'published', 'PHP', '|Δ|');
$errors = [];
$exact = 0;
foreach ($fixture['pairs'] as $p) {
    $score = Similarity::cosine($embeddings->embed($p['a']), $embeddings->embed($p['b']));
    $errors[] = abs($score - $p['score']);
    $exact += (sprintf('%.4f', $score) === sprintf('%.4f', $p['score'])) ? 1 : 0;
    printf(
        "   %-28s %-34s %9.4f %10.6f %8.1e\n",
        mb_strimwidth($p['a'], 0, 28, '…'),
        mb_strimwidth($p['b'], 0, 34, '…'),
        $p['score'],
        $score,
        end($errors),
    );
}
printf(
    "\n   %d/%d identical to 4 decimals | max |Δ| %.1e | mean |Δ| %.1e (rounding alone allows 5.0e-05)\n",
    $exact,
    count($errors),
    max($errors),
    array_sum($errors) / count($errors),
);

// 2. Reference embeddings.
$refPath = "{$root}/tests/fixtures/reference-embeddings.json";
echo "\n2. Reference embeddings (dimension by dimension)\n\n";
if (!is_file($refPath)) {
    echo "   Not generated. Run once (needs Python + sentence-transformers):\n";
    echo "     pip install sentence-transformers && python3 tools/generate-reference-embeddings.py\n";
} else {
    $ref = json_decode((string) file_get_contents($refPath), true, 512, JSON_THROW_ON_ERROR);
    printf("   reference: %s, sentence-transformers %s, torch %s\n\n", $ref['model'], $ref['sentence_transformers'], $ref['torch']);
    printf("   %-44s %7s %10s %10s %14s\n", 'text', 'tokens', 'max |Δ|', 'mean |Δ|', 'cosine');
    $all = [];
    foreach ($ref['items'] as $item) {
        $php = $model->embed($item['text']);
        $diffs = array_map(static fn ($a, $b) => abs($a - $b), $php, $item['embedding']);
        $all[] = max($diffs);
        printf(
            "   %-44s %7d %10.2e %10.2e %14.10f\n",
            json_encode(mb_strimwidth($item['text'], 0, 40, '…'), JSON_UNESCAPED_UNICODE),
            $model->tokenizer()->encode($item['text'])->length(),
            max($diffs),
            array_sum($diffs) / count($diffs),
            Vector::cosine($php, $item['embedding']),
        );
    }
    printf("\n   worst max |Δ| over %d texts: %.2e\n", count($all), max($all));
}

// 3. Performance.
echo "\n3. Performance (one embedding, best of 3 after warm-up)\n\n";
foreach (['Short query.', 'The weather is lovely today, so we are going for a long walk in the park.', str_repeat('A sentence of moderate length for timing purposes. ', 6)] as $text) {
    $n = $model->tokenizer()->encode($text)->length();
    $model->embed($text);
    $best = INF;
    for ($r = 0; $r < 3; $r++) {
        $t = microtime(true);
        $model->embed($text);
        $best = min($best, microtime(true) - $t);
    }
    printf("   %3d tokens: %6.0f ms\n", $n, $best * 1000);
}
echo "\n";
