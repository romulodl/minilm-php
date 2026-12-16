<?php
// Independent cross-check, not a timing series. First-access hooks from instrument.py (no option).
use MinilmPhp\Model\MiniLM;
use MinilmPhp\Tasks\Embeddings;
use MinilmPhp\Tasks\Similarity;
require 'vendor/autoload.php';
$jit = opcache_get_status(false)['jit'];
if (!$jit['on'] || $jit['kind'] !== 5) throw new RuntimeException();
fwrite(STDERR,json_encode([$jit,(new ReflectionClass(Embeddings::class))->getFileName()])."\n");
$model = MiniLM::load('models/all-minilm-l6-v2');
$cache = new Embeddings($model);
$rank = new Similarity($cache);
$docs = file(__DIR__.'/A.txt', FILE_IGNORE_NEW_LINES);
$query = 'How does the encoder work?';
foreach ([null,null,null,17] as $i => $k) {
    $evictions = $calls = 0;
    $inferred = [];
    $out = $rank->rank($query, $docs, $k);
    if (!$i) $ref = $out;
    $queryHit = $inferred[$query];
    unset($inferred[$query]);
    $hits = count(array_filter($inferred));
    $misses = count($inferred) - $hits;
    if (count($inferred) !== 2000 || $calls !== $misses + (int)!$queryHit || $out !== array_slice($ref,0,$k)) throw new RuntimeException();
    $sha = hash('sha256',serialize($out));
    echo json_encode(compact('i','k','queryHit','hits','misses','calls','evictions','sha')), "\n";
}
$off = new Embeddings($model, 0);
$calls = 0;
$inferred = [];
$docs = ['a','a','b','a'];
$sha = hash('sha256',serialize($off->embedMany($docs)));
if ($calls !== 4 || $off->cacheCount() !== 0 || array_filter($inferred)) throw new RuntimeException();
echo json_encode(['disabled',$calls,$sha]), "\n";
