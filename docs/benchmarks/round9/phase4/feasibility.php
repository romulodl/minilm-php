<?php

declare(strict_types=1);

use MinilmPhp\Tasks\Similarity;
use MinilmPhp\Tensor\Vector;
use Random\Engine\Mt19937;
use Random\Randomizer;

require 'vendor/autoload.php';
$jit = opcache_get_status(false)['jit'];
if (PHP_VERSION !== '8.4.28' || !$jit['on'] || $jit['kind'] !== 5) throw new RuntimeException('Runtime');
foreach ([Vector::class, Similarity::class] as $class) {
    $path = (new ReflectionClass($class))->getFileName();
    if (!str_starts_with($path, getcwd().'/src/')) throw new RuntimeException($path);
    $paths[] = $path;
}
echo json_encode([PHP_BINARY, PHP_VERSION, ini_get('memory_limit'), $jit, $paths, realpath('models')]), "\n";
function sample(string $stage, int $n): void
{
    echo json_encode([$stage, $n, memory_get_usage(), memory_get_usage(true), memory_get_peak_usage(), memory_get_peak_usage(true)]), "\n";
}
function unit(Randomizer $rng): array
{
    $v = [];
    for ($j = 0; $j < 384; ++$j) $v[] = $rng->getInt(-1073741824, 1073741823) / 1073741824;
    return Vector::normalize($v);
}
$q = unit(new Randomizer(new Mt19937(90401)));
$rng = new Randomizer(new Mt19937(90402));
$hash = hash_init('sha256');
$corpus = [];
$n = (int) ($argv[1] ?? 100000);
sample('start', 0);
for ($i = 1; $i <= $n; ++$i) {
    $corpus[] = $v = unit($rng);
    hash_update($hash, pack('E*', ...$v));
    unset($v);
    if ($i % 10000 === 0 || $i === 1000 || $i >= 80000 && $i % 1000 === 0) sample('build', $i);
}
echo json_encode([hash_final($hash), hash('sha256', pack('E*', ...$q))]), "\n";
foreach ([10, null] as $k) {
    memory_reset_peak_usage();
    sample('before', $n);
    $hits = Similarity::search($q, $corpus, $k);
    sample('results', count($hits));
    echo hash('sha256', serialize($hits)), "\n";
    sample('hashed', count($hits));
    unset($hits);
    sample('released', $n);
}
