<?php
use MinilmPhp\Tasks\Similarity;
foreach ([10,null] as $k) {
    $counts = array_fill_keys(['query','documents','dots','hitRows','inserts'],0);
    $out = Similarity::search($query,$corpus,$k);
    $sha = hash('sha256',serialize($out));
    record(compact('k','counts','sha'));
    unset($out);
}
