<?php
require 'vendor/autoload.php';
function used(): int {
    $j = opcache_get_status(false)['jit'];
    if (!$j['on'] || $j['kind'] !== 5) throw new Exception('JIT');
    return $j['buffer_size'] - $j['buffer_free'];
}
$m = MinilmPhp\Model\MiniLM::load('models/all-minilm-l6-v2');
echo json_encode(['load',used()]),"\n";
$m->embed('Hello!');
$m->embed(str_repeat('the ',62));
echo json_encode(['warm',used()]),"\n";
foreach ([9,64,256,9] as $n) {
    $pid=pcntl_fork();
    if ($pid===-1) throw new Exception('fork');
    if (!$pid) {
        $m->encoder()->embedding->reopenAfterFork();
        $text=str_repeat('the ',$n-2);
        for ($i=1;$i<=6;$i++) {
            $before=used(); $start=hrtime(true); $v=$m->embed($text); $elapsed=(hrtime(true)-$start)/1e6;
            echo json_encode([getmypid(),$n,$i,$elapsed,$before,used(),hash('sha256',serialize($v))]),"\n";
        }
        exit(0);
    }
    if (pcntl_waitpid($pid,$s)!==$pid || $s!==0) throw new Exception('child');
    echo json_encode(['parent',used()]),"\n";
}
