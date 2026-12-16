<?php

declare(strict_types=1);

use MinilmPhp\Tasks\Similarity;
use MinilmPhp\Tensor\Vector;
use Random\Engine\Mt19937;
use Random\Randomizer;

require dirname(__DIR__) . '/vendor/autoload.php';

function record(array $data): void
{
    echo json_encode($data, JSON_THROW_ON_ERROR), "\n";
}

function status(): void
{
    $jit = opcache_get_status(false)['jit'];
    if (PHP_VERSION !== '8.4.28' || !$jit['on'] || $jit['kind'] !== 5 || ini_get('memory_limit') !== '1536M') {
        throw new RuntimeException('Unexpected benchmark runtime');
    }
    foreach ([Vector::class, Similarity::class] as $class) {
        $path = (new ReflectionClass($class))->getFileName();
        if (!str_starts_with($path, realpath(dirname(__DIR__)) . '/src/')) {
            throw new RuntimeException($path);
        }
        $paths[$path] = hash_file('sha256', $path);
    }
    record([PHP_BINARY, PHP_VERSION, $jit, $paths, realpath(dirname(__DIR__) . '/models')]);
}

function unit(Randomizer $rng, int $dimensions): array
{
    $v = [];
    for ($j = 0; $j < $dimensions; ++$j) {
        $v[] = $rng->getInt(-1073741824, 1073741823) / 1073741824;
    }
    return Vector::normalize($v);
}

function distribution(array $values): array
{
    sort($values, SORT_NUMERIC);
    return array_map(static fn (float $p) => $values[(int) ($p * (count($values) - 1))], [0, .05, .5, .95, 1]);
}

function searchSample(array $query, array $corpus, ?int $k, string $label, bool $primary = false): void
{
    $n = count($corpus);
    $d = count($query);
    memory_reset_peak_usage();
    $live = memory_get_usage();
    $reserved = memory_get_usage(true);
    $start = hrtime(true);
    $hits = Similarity::search($query, $corpus, $k);
    $ms = (hrtime(true) - $start) / 1e6;
    $peak = memory_get_peak_usage();
    $peakReserved = memory_get_peak_usage(true);
    $held = memory_get_usage();
    $sha = hash('sha256', serialize($hits));
    if (count($hits) !== min($k ?? $n, $n)) {
        throw new RuntimeException('Count');
    }
    if ($primary) {
        $expected = $k === null ? '4c5adae92186204fc3d130f7cd19b6cbb45adc902a5922bdeb63b13815a02603'
            : 'bdca6c8cb2eb269135eef216ee18a0046afca4038bcc2ed1b83afce38a9b5ecb';
        if ($sha !== $expected) {
            throw new RuntimeException($sha);
        }
        if ($k === null) {
            record(['scores' => distribution(array_column($hits, 'score'))]);
        }
    }
    unset($hits);
    $released = memory_get_usage();
    record(compact('label', 'n', 'd', 'k', 'ms', 'sha', 'live', 'reserved', 'peak', 'peakReserved', 'held', 'released'));
}

status();
$mode = $argv[1] ?? 'score';
if ($mode === 'sweep') {
    foreach ([0, 1, 2, 8, 32, 128, 384, 768, 1024] as $d) {
        $rng = new Randomizer(new Mt19937(90402));
        $query = unit(new Randomizer(new Mt19937(90401)), $d);
        $corpus = [];
        foreach ($d === 8 ? [0, 1, 10, 100, 1000, 10000, 50000, 100000] : [1000] as $n) {
            while (count($corpus) < $n) {
                $corpus[] = unit($rng, $d);
            }
            $keys = [0, 1, 2, 3, 5, 10, 20, 50, 100, 1000, 10000, intdiv($n, 4), intdiv($n, 2), $n - 1, $n, $n + 1, null];
            foreach (array_unique($keys) as $k) {
                if ($k === null || $k >= 0) {
                    searchSample($query, $corpus, $k, 'sweep');
                }
            }
        }
    }
    status();
    exit;
}
record(['start', memory_get_usage(), memory_get_usage(true)]);
$query = unit(new Randomizer(new Mt19937(90401)), 384);
$rng = new Randomizer(new Mt19937(90402));
$hash = hash_init('sha256');
$corpus = [];
for ($i = 0; $i < 100000; ++$i) {
    $corpus[] = unit($rng, 384);
    hash_update($hash, pack('E*', ...$corpus[$i]));
}
$corpusSha = hash_final($hash);
$querySha = hash('sha256', pack('E*', ...$query));
if ($corpusSha !== '3fae8c7d285ae4ea870827fdd5e72cc8c41011521553b824e1d5bc1688c1e30e'
    || $querySha !== '83c0c8c60eeaa885f498973cb9519690d426c2d3e4da0e953eae2980125dfd45') {
    throw new RuntimeException('Input mismatch');
}
record(['built', memory_get_usage(), memory_get_usage(true), $corpusSha, $querySha,
    hash('sha256', pack('E*', ...$corpus[0])), hash('sha256', pack('E*', ...$corpus[99999]))]);
if ($mode === 'profile') {
    require $argv[2];
} else {
    for ($i = 0; $i <= ($mode === 'screen' ? 10 : 0); ++$i) {
        foreach ([10, null] as $k) {
            searchSample($query, $corpus, $k, (string) $i, true);
        }
    }
}
record(['norms' => distribution(array_map(Vector::norm(...), $corpus)), 'queryNorm' => Vector::norm($query)]);
status();
