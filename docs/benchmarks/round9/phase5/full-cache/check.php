<?php
function sample($stage){
    $s=opcache_get_status(true);
    $files=array_filter(array_keys($s['scripts']),fn($f)=>str_contains($f,'/v1/'));
    echo json_encode([$stage,hrtime(true),memory_get_usage(),memory_get_usage(true),memory_get_peak_usage(),memory_get_peak_usage(true),(int)shell_exec('ps -o rss= -p '.getmypid()),getrusage()['ru_maxrss'],$s['memory_usage'],$s['jit'],count($files),$s['cache_full'],$s['opcache_statistics']]),"\n";
}
sample('start');require 'vendor/autoload.php';sample('autoload');
$dir='models/all-minilm-l6-v2';
for($i=0;$i<2;$i++){
    $t=hrtime(true);$l=MinilmPhp\Model\ModelLoader::load($dir);$split=hrtime(true);
    $property=new ReflectionProperty($l,'generated');$n=count($property->getValue($l));
    $e=MinilmPhp\Layers\Encoder::fromLoader($l);$end=hrtime(true);
    echo json_encode(['load',($split-$t)/1e6,($end-$split)/1e6,$n,count($property->getValue($l))]),"\n";sample('projected');unset($e,$l);sample('released');
}
$m=MinilmPhp\Model\MiniLM::load($dir);sample('model');
for($i=0;$i<4;$i++){echo hash('sha256',json_encode($m->embed('Hello!'))."\n"),"\n";sample("embed$i");}
unset($m);sample('end');
