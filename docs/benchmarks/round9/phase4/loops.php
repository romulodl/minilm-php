<?php
// Synthetic microdiagnostic. Not part of the acceptance timings.
use MinilmPhp\Tasks\Similarity;
use MinilmPhp\Tensor\Vector;
require 'vendor/autoload.php';
echo json_encode([opcache_get_status(false)['jit'],(new ReflectionClass(Similarity::class))->getFileName()]),"\n";
$q = array_fill(0,384,0.5);
$rng = new Random\Randomizer(new Random\Engine\Mt19937(940));
foreach ([8,384] as $d) {
    $docs = [];
    $q = array_slice(array_fill(0,384,0.5),0,$d);
    for ($i=0;$i<5000;++$i) {
        $v = [];
        for ($j=0;$j<$d;++$j) $v[] = $rng->getInt(-10000,10000)/10000;
        $docs[] = $v;
    }
    for ($i=0;$i<=5;++$i) {
        $start = hrtime(true);
        foreach ($docs as $v) $x = Vector::norm($v);
        $a = hrtime(true);
        foreach ($docs as $v) $x = Vector::dot($q,$v);
        $b = hrtime(true);
        foreach ($docs as $v) $x = Vector::cosine($q,$v);
        $c = hrtime(true);
        foreach ($docs as $v) $x = Similarity::cosine($q,$v);
        $e = hrtime(true);
        $out = Similarity::search($q,$docs,10);
        $f = hrtime(true);
        echo json_encode([$d,$i,($a-$start)/1e6,($b-$a)/1e6,($c-$b)/1e6,($e-$c)/1e6,($f-$e)/1e6,hash('sha256',serialize($out))]),"\n";
        unset($out);
    }
}
echo json_encode(opcache_get_status(false)['jit']),"\n";
