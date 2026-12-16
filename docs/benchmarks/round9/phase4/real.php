<?php

declare(strict_types=1);

use MinilmPhp\Model\MiniLM;
use MinilmPhp\Tasks\Embeddings;
use MinilmPhp\Tasks\Similarity;

require 'vendor/autoload.php';
$jit = opcache_get_status(false)['jit'];
if (!$jit['on'] || $jit['kind'] !== 5 || PHP_VERSION !== '8.4.28') throw new RuntimeException();
foreach ([MiniLM::class, Embeddings::class, Similarity::class] as $class) {
    $path = (new ReflectionClass($class))->getFileName();
    if (!str_starts_with($path, getcwd().'/src/')) throw new RuntimeException($path);
    $paths[] = $path;
}
fwrite(STDERR, json_encode([$jit, $paths, realpath('models')])."\n");
$model = MiniLM::load('models/all-minilm-l6-v2');
$cache = new Embeddings($model, 5000);
$rank = new Similarity($cache);
$a = file(__DIR__.'/../phase3/A.txt', FILE_IGNORE_NEW_LINES);
$b = file(__DIR__.'/../phase3/B.txt', FILE_IGNORE_NEW_LINES);
$query = 'How does the encoder work?';
$known = [
    'A-full' => 'f88485afa32c127e7314977f3ce9fab8c828f6d77dc4cf173bae65ea22de74bc',
    'A-17' => 'e437526c925437a1176fe1cc2569e74b777ff055c74bf6c9f08a95c409bd2d9c',
    'B-full' => 'aa965346bf6d643de7886d893ec85eaddb48554837a4e80654942ca9f327e4cc',
];
foreach (['A'=>$a,'B'=>$b,'both'=>[...$a,...$b],'duplicates'=>[$a[0],...$a,$a[0]]] as $name=>$docs) {
    $vectors = $cache->embedMany($docs);
    $input = hash('sha256', serialize($vectors));
    foreach ([$query, $docs[0], 'What is cosine similarity?'] as $j=>$text) {
        $q = $cache->embed($text);
        foreach ([null,1,10,17,100] as $k) {
            $start = hrtime(true);
            $out = Similarity::search($q,$vectors,$k);
            $ms = (hrtime(true)-$start)/1e6;
            $ranked = $rank->rank($text,$docs,$k);
            if ($k === null) $full = $out;
            $rows = array_map(fn ($hit) => ['index'=>$hit['index'],'text'=>$docs[$hit['index']],'score'=>$hit['score']],$out);
            if ($out !== array_slice($full,0,$k) || $rows !== $ranked) throw new RuntimeException('ranking');
            $sha = hash('sha256',serialize($out));
            $rankSha = hash('sha256',serialize($ranked));
            $key = $name.'-'.($k ?? 'full');
            if (!$j && isset($known[$key]) && $known[$key] !== $rankSha) throw new RuntimeException($key);
            echo json_encode(compact('name','j','k','input','sha','rankSha','ms')),"\n";
            unset($out,$ranked,$rows);
        }
    }
}
foreach ([0,1000] as $size) {
    $service = new Similarity(new Embeddings($model,$size));
    $docs = [$a[0],$a[0],$b[0],$a[0],$b[0],$a[0],$a[0],$a[0]];
    foreach ([null,1,2,null] as $k) {
        $out = $service->rank($query,$docs,$k);
        if ($out !== $rank->rank($query,$docs,$k)) throw new RuntimeException('cache');
        echo json_encode([$size,$k,hash('sha256',serialize($out))]),"\n";
    }
}
fwrite(STDERR, json_encode(opcache_get_status(false)['jit'])."\n");
