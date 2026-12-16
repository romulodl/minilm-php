<?php

declare(strict_types=1);

// Run from an isolated tree instrumented by phase3/instrument.py.
use MinilmPhp\Model\MiniLM;
use MinilmPhp\Tasks\Embeddings;
use MinilmPhp\Tasks\Similarity;

require 'vendor/autoload.php';
[, $dir, $mode] = $argv;
$jit = opcache_get_status(false)['jit'];
if (PHP_VERSION !== '8.4.28' || !$jit['on'] || $jit['kind'] !== 5) throw new RuntimeException('Runtime');
foreach ([MiniLM::class, Embeddings::class, Similarity::class] as $class) {
    $path = (new ReflectionClass($class))->getFileName();
    if (!str_starts_with($path, getcwd().'/src/')) throw new RuntimeException($path);
    $paths[] = $path;
}
fwrite(STDERR, json_encode([PHP_BINARY, PHP_VERSION, $jit, $paths, realpath('models')])."\n");
$model = MiniLM::load('models/all-minilm-l6-v2');
$a = file("$dir/A.txt", FILE_IGNORE_NEW_LINES);
$b = file("$dir/B.txt", FILE_IGNORE_NEW_LINES);
$query = 'How does the encoder work?';
if (count(array_unique([...$a, ...$b, $query])) !== 4001) throw new RuntimeException('Corpus');

function scenario(string $label, iterable $batches, int $capacity = 1000, string $action = 'batch'): void
{
    global $model, $query, $calls, $boundary, $evictions, $inferred, $mode;
    $cache = $capacity === 1000 ? new Embeddings($model) : new Embeddings($model, $capacity);
    $rank = new Similarity($cache);
    $keys = new ReflectionProperty($cache, 'cache');
    $ranking = in_array($action, ['rank', 'top'], true);
    foreach ($batches as $i => $docs) {
        $calls = $evictions = 0;
        $boundary = null;
        $inferred = [];
        $before = $cache->cacheCount();
        $n = count($docs);
        $unique = count(array_unique($docs));
        memory_reset_peak_usage();
        $live = memory_get_usage();
        $start = hrtime(true);
        $out = match ($action) {
            'rank', 'top' => $rank->rank($query, $docs, $action === 'top' ? 4 : null),
            'single' => [$cache->embed($docs[0])],
            default => $cache->embedMany($docs),
        };
        $ms = (hrtime(true) - $start) / 1e6;
        $peak = memory_get_peak_usage();
        $withResult = memory_get_usage();
        $sha = hash('sha256', serialize($out));
        $binary = $ranking ? null : hash('sha256', implode('', array_map(Embeddings::toBinary(...), $out)));
        unset($out);
        $after = $cache->cacheCount();
        $qm = $ranking ? $boundary : 0;
        $qh = (int) $ranking - $qm;
        $miss = $calls - $qm;
        $reuse = 0;
        if ($unique !== $n || ($ranking && in_array($query, $docs, true))) {
            // Diagnostic copies record the first access per key, including the query.
            $reuse = $n - $miss - (count(array_filter($inferred)) - $qh);
        }
        $hits = $n - $miss - $reuse;
        $inferred = [];
        $released = memory_get_usage();
        if ($after > $capacity || $qm === null || $hits < 0 || $reuse < 0 ||
            $calls + $hits + $reuse + $qh !== $n + (int) $ranking) throw new RuntimeException($label);
        $order = $capacity <= 10 ? array_keys($keys->getValue($cache)) : null;
        echo json_encode(compact('label','i','capacity','n','unique','before','after','qh','qm','hits','miss',
            'reuse','calls','evictions','ms','live','peak','withResult','released','sha','binary','order'), JSON_THROW_ON_ERROR), "\n";
    }
}

$dups = [$query, 'a', 'a', 'b', 'c', 'd', 'a', $query];
if ($mode === 'score') {
    scenario('warm', [$a], action: 'rank');
    scenario('W3', array_fill(0, 11, $a), action: 'rank');
} elseif ($mode === 'probe') {
    scenario('trace', array_map(fn ($x) => [$x], str_split('qabcqabc')), 2, 'single');
    foreach ([1,2,3] as $n) scenario("fit$n", array_fill(0, 2, array_slice($a, 0, $n)), 2);
    scenario('W3', [$a,$a], action: 'rank');
} elseif ($mode === 'real') {
    scenario('W2', [$a,$a,$a]);
    scenario('B', [$b], action: 'rank');
    scenario('W6', [$dups,$dups], 2, 'top');
} elseif ($mode === 'policy') {
    scenario('W1', array_map(fn ($x) => [$x], str_split('abac')), 2, 'single');
    scenario('W1hot', array_fill(0, 12, array_slice($a, 0, 100)), 100);
    scenario('W2', [$a,$a,$a]);
    scenario('W3', array_fill(0, 5, $a), action: 'rank');
    scenario('W4a', [$a,$b,$a,$b,$a,$b]);
    scenario('W4b', [$a,$a,$b,$b,$a,$a]);
    $hot = array_slice($b, 0, 10);
    scenario('W5', [$hot,$hot,$a,$hot]);
    scenario('W5full', [$b,$hot,$hot,$a,$hot]);
    scenario('W5age', [$hot,$hot,$a,$a,$a,$hot]);
    scenario('W6', [$dups,$dups], 2, 'top');
    scenario('W6large', [[$a[0], ...$a, $a[0]], $a]);
    $shuffle = (new Random\Randomizer(new Random\Engine\Mt19937(93)))->shuffleArray($a);
    scenario('W7', [$a,array_reverse($a),$shuffle,[...array_slice($a,500),...array_slice($a,0,500)]]);
    scenario('W8', [$dups,$dups], 0);
    foreach ([0,1,2,10,100,999,1000,1001,2000,2001] as $c) {
        foreach (array_unique([$c-1,$c,$c+1,2*$c]) as $n) {
            if ($n < 0) continue;
            $set = $n ? array_map('strval', range(1,$n)) : [];
            scenario("W9-$c-$n", [$set,$set], $c);
        }
    }
    scenario('W10', (function () use ($hot) {
        for ($i = 0; $i < 1000; ++$i) yield array_map('strval', range(200*$i,200*$i+199));
        yield $hot;
        yield $hot;
    })(), 100);
} else throw new InvalidArgumentException($mode);
