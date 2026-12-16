<?php
// Separate diagnostic replay only. Never load in a scored process.
use MinilmPhp\Tensor\Vector;
use MinilmPhp\Tasks\Similarity;

class CountHeap extends SplMinHeap
{
    public int $comparisons = 0;
    public function compare(mixed $a, mixed $b): int
    {
        ++$this->comparisons;
        return parent::compare($a,$b);
    }
}
function operations(array $scores, string $order): void
{
    $heap = new CountHeap();
    $replacements = $rejects = $checks = 0;
    foreach ($scores as $i=>$score) {
        if ($i >= 10) {
            ++$checks;
            if ($score <= $heap->top()[0]) {
                ++$rejects;
                continue;
            }
            ++$replacements;
            $heap->extract();
        }
        $heap->insert([$score,-$i]);
    }
    $inserts = 10+$replacements;
    $start = hrtime(true);
    foreach ($heap as [$score,$neg]) $hits[] = ['index'=>-$neg,'score'=>$score];
    $hits = array_reverse($hits);
    $drain = (hrtime(true)-$start)/1e6;
    $comparisons = $heap->comparisons;
    $sha = hash('sha256',serialize($hits));
    $docs = array_map(fn ($x) => [$x,1.0],$scores);
    $query = [1.0,0.0];
    $start = hrtime(true);
    $out = Similarity::search($query,$docs,10);
    $search = (hrtime(true)-$start)/1e6;
    if ($out !== array_slice(Similarity::search($query,$docs),0,10)) throw new RuntimeException($order);
    record(compact('order','checks','comparisons','replacements','rejects','inserts','drain','sha','search'));
}
for ($pass = 0; $pass < 6; ++$pass) {
    $t = hrtime(true);
    foreach ($corpus as $v) $qn = Vector::norm($query);
    $a = hrtime(true);
    foreach ($corpus as $v) $dn = Vector::norm($v);
    $b = hrtime(true);
    foreach ($corpus as $v) $dot = Vector::dot($query,$v);
    $c = hrtime(true);
    $scores = [];
    foreach ($corpus as $v) $scores[] = Vector::cosine($query,$v);
    $d = hrtime(true);
    $hits = [];
    foreach ($scores as $i=>$score) $hits[] = ['index'=>$i,'score'=>$score];
    $e = hrtime(true);
    usort($hits,static fn ($a,$b) => $b['score'] <=> $a['score']);
    $f = hrtime(true);
    $top = array_slice($hits,0,10);
    $g = hrtime(true);
    record(['pass'=>$pass,'query'=>($a-$t)/1e6,'doc'=>($b-$a)/1e6,'dot'=>($c-$b)/1e6,'cosine'=>($d-$c)/1e6,
        'hits'=>($e-$d)/1e6,'sort'=>($f-$e)/1e6,'slice'=>($g-$f)/1e6,'sha'=>hash('sha256',serialize($top))]);
    unset($hits,$top);
    if ($pass < 5) unset($scores);
}
$buffer = [];
$cut = -INF;
$allocations = $callbacks = 0;
$compare = static function ($a,$b) use (&$callbacks) { ++$callbacks; return $b['score'] <=> $a['score']; };
foreach ($scores as $i=>$score) {
    $all[] = ['index'=>$i,'score'=>$score];
    if ($score > $cut) {
        ++$allocations;
        $buffer[] = ['index'=>$i,'score'=>$score];
        if (count($buffer) === 20) {
            usort($buffer,$compare);
            $buffer = array_slice($buffer,0,10);
            $cut = $buffer[9]['score'];
        }
    }
}
usort($buffer,$compare);
$bufferCallbacks = $callbacks;
$callbacks = 0;
usort($all,$compare);
record(compact('allocations','bufferCallbacks','callbacks'));
unset($all);
operations($scores,'random');
sort($scores);
operations($scores,'ascending');
operations(array_reverse($scores),'descending');
operations(array_fill(0,100000,0.0),'equal');
operations(array_map(fn ($i)=> ($i%2 ? -1.0 : 1.0),range(0,99999)),'alternating');
foreach (['SplMinHeap','SplPriorityQueue'] as $type) {
    $start = hrtime(true);
    for ($i=0;$i<100000;++$i) $h = new $type();
    $objects = (hrtime(true)-$start)/1e6;
    $start = hrtime(true);
    foreach ($scores as $i=>$score) {
        if ($i >= 10) {
            if ($score <= $h->top()[0]) continue;
            $h->extract();
        }
        if ($type === 'SplMinHeap') $h->insert([$score,-$i]);
        else $h->insert([$score,$i],[-$score,$i]);
    }
    $scan = (hrtime(true)-$start)/1e6;
    record(compact('type','objects','scan'));
}
$small = array_slice($corpus,0,128);
for ($i=0;$i<=1000;++$i) {
    $q = $small[$i%128];
    $out = Similarity::search($q,$small,10);
    if ($out[0]['index']!==$i%128) throw new RuntimeException();
    unset($out);
    if ($i%100===0) record(['iteration'=>$i,'live'=>memory_get_usage(),'reserved'=>memory_get_usage(true)]);
}
