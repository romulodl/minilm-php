<?php

declare(strict_types=1);

/**
 * Benchmark the tensor operations at real MiniLM sizes, using the real weights.
 *
 * Runs every operation of one encoder layer (projections, attention maths,
 * feed-forward, LayerNorms) for a sequence of N tokens, prints the time of
 * each, and extrapolates to a full 6-layer forward pass.
 *
 * Usage:
 *   php tools/benchmark-tensor.php [tokens=16]
 *
 * With JIT (recommended, ~5-6× faster):
 *   php -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M \
 *       tools/benchmark-tensor.php [tokens]
 */

use MinilmPhp\Model\ModelLoader;
use MinilmPhp\Tensor\Activation;
use MinilmPhp\Tensor\Matrix;
use MinilmPhp\Tensor\Operations;

require dirname(__DIR__) . '/vendor/autoload.php';

$tokens = max(1, (int) ($argv[1] ?? 16));
$model = ModelLoader::load(dirname(__DIR__) . '/models/all-minilm-l6-v2');
$config = $model->config();
$h = $config->hiddenSize;
$heads = $config->numHeads;
$d = $config->headSize();

$jit = function_exists('opcache_get_status') && (opcache_get_status(false)['jit']['on'] ?? false);
printf("PHP %s, JIT %s, %d tokens\n\n", PHP_VERSION, $jit ? 'ON' : 'off', $tokens);

/**
 * Time a callable: one warm-up run, then the best of three.
 *
 * @param string   $label Row label.
 * @param float    $flops Floating-point operations per run, for the MFLOP/s column (0 = skip).
 * @param callable $fn    Work to time; its return value is passed back.
 *
 * @return mixed What $fn returned.
 */
function timed(string $label, float $flops, callable $fn): mixed
{
    global $total;
    $result = $fn();
    $best = INF;
    for ($r = 0; $r < 3; $r++) {
        $t = microtime(true);
        $result = $fn();
        $best = min($best, microtime(true) - $t);
    }
    $total += $best;
    printf("  %-34s %8.2f ms %s\n", $label, $best * 1000, $flops > 0 ? sprintf('%6.0f MFLOP/s', $flops / $best / 1e6) : '');

    return $result;
}

// Layer-0 weights and a realistic input (embeddings of arbitrary token ids).
$p = 'encoder.layer.0.';
$w = [];
foreach (['attention.self.query', 'attention.self.key', 'attention.self.value', 'attention.output.dense', 'intermediate.dense', 'output.dense'] as $n) {
    $w[$n] = [$model->matrix("{$p}{$n}.weight"), $model->vector("{$p}{$n}.bias")];
}
$x = $model->rowsMatrix('embeddings.word_embeddings.weight', array_map(static fn ($i) => 1000 + 37 * $i, range(0, $tokens - 1)));
$ones = array_fill(0, $h, 1.0);
$zeros = array_fill(0, $h, 0.0);
$total = 0.0;

echo "One encoder layer:\n";
$lin = 2.0 * $tokens * $h * $h;
$q = timed('Q projection  [N,384]·[384,384]ᵀ', $lin, fn () => Operations::linear($x, ...$w['attention.self.query']));
$k = timed('K projection', $lin, fn () => Operations::linear($x, ...$w['attention.self.key']));
$v = timed('V projection', $lin, fn () => Operations::linear($x, ...$w['attention.self.value']));
$ctx = timed('attention, 12 heads (QKᵀ, softmax, PV)', 4.0 * $tokens * $tokens * $h, function () use ($q, $k, $v, $heads, $d) {
    $parts = [];
    for ($i = 0; $i < $heads; $i++) {
        $qh = Operations::sliceColumns($q, $i * $d, $d);
        $kh = Operations::sliceColumns($k, $i * $d, $d);
        $vh = Operations::sliceColumns($v, $i * $d, $d);
        $probs = Operations::softmaxRows(Operations::scale(Operations::matmulTransposed($qh, $kh), 1 / sqrt($d)));
        $parts[] = Operations::matmulTransposed($probs, Operations::transpose($vh));
    }
    return Operations::concatColumns($parts);
});
$att = timed('attention output projection', $lin, fn () => Operations::linear($ctx, ...$w['attention.output.dense']));
$res = timed('residual add + LayerNorm', 0, fn () => Operations::layerNorm(Operations::add($att, $x), $ones, $zeros));
$mid = timed('FFN up    [N,384]·[1536,384]ᵀ', 4 * $lin, fn () => Operations::linear($res, ...$w['intermediate.dense']));
$act = timed('GELU (exact, erf)', 0, fn () => Activation::gelu($mid));
$out = timed('FFN down  [N,1536]·[384,1536]ᵀ', 4 * $lin, fn () => Operations::linear($act, ...$w['output.dense']));
timed('residual add + LayerNorm', 0, fn () => Operations::layerNorm(Operations::add($out, $res), $ones, $zeros));

printf("\n  %-34s %8.2f ms\n", 'one layer', $total * 1000);
printf("  %-34s %8.2f ms  (6 layers)\n", 'estimated forward pass', $total * 6000);
printf("  %-34s %8.1f MB\n", 'peak memory', memory_get_peak_usage() / 1048576);
