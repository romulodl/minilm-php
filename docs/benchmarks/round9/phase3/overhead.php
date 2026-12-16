<?php
// Diagnostic only. Constant-time model, no counters or event hooks.
use MinilmPhp\Tasks\Embeddings;
require 'vendor/autoload.php';
final class ConstantVector
{
    public function embed(string $text): array { return [1.0]; }
}
class_alias(ConstantVector::class, MinilmPhp\Model\MiniLM::class);
$model = new ConstantVector();
$docs = file(__DIR__.'/A.txt', FILE_IGNORE_NEW_LINES);
$jit = opcache_get_status(false)['jit'];
if (!$jit['on'] || $jit['kind'] !== 5) throw new RuntimeException();
fwrite(STDERR, json_encode([$jit,(new ReflectionClass(Embeddings::class))->getFileName()])."\n");
foreach ([100,2000] as $n) {
    $batch = array_slice($docs, 0, $n);
    $service = new Embeddings($model);
    $service->embedMany($batch);
    for ($i = 0; $i <= 10; ++$i) {
        memory_reset_peak_usage();
        $live = memory_get_usage();
        $t = hrtime(true);
        for ($j = 0; $j < 100; ++$j) $service->embedMany($batch);
        $ms = (hrtime(true) - $t) / 1e8;
        $peak = memory_get_peak_usage() - $live;
        echo json_encode(compact('n','i','ms','peak')), "\n";
    }
}
