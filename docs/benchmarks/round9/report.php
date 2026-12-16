<?php
chdir(__DIR__);
$expected = json_decode(file_get_contents('hashes.json'), true);
foreach (file('stream.jsonl') as $line) {
    [$label, $ms, $n, $workers, $hash] = json_decode($line, true);
    if ($workers !== 1 || $hash !== $expected[$n]) throw new Exception($line);
    $times[$label][] = $ms;
    $counts[$label] = $n;
}
foreach (glob('*-steady.jsonl') as $file) {
    $label = basename($file, '.jsonl');
    foreach (file($file) as $line) {
        $row = json_decode($line, true);
        if ($row[6] !== '3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57') throw new Exception($line);
        $times[$label][] = $row[0];
        $counts[$label] = 7;
    }
}
echo "series median_ms p95_ms texts/s\n";
foreach ($times as $label => $samples) {
    if (count($samples) !== 10) throw new Exception($label);
    sort($samples);
    $median = $med[$label] = ($samples[4] + $samples[5]) / 2;
    printf("%s %.3f %.3f %.3f\n", $label, $median, $samples[9], 1000 * $counts[$label] / $median);
}
foreach (['A','B','diag'] as $pair) {
    foreach (['r7','cli'] as $v) {
        $key = "$pair-$v";
        $start = 7 * $med["$key-startup"];
        $load = 7 * $med["$key-load"];
        printf("%s W1 startup/load increment/remainder %.3f %.3f %.3f\n", $key, $start, $load-$start, $med["$key-W1"]-$load);
    }
    if ($pair !== 'diag') foreach (['W3','steady'] as $gate) {
        $ratio = $med["$pair-cli-$gate"] / $med["$pair-r7-$gate"];
        printf("%s %s %.4f%% %s\n", $pair, $gate, 100*$ratio, $ratio <= 1.02 ? 'PASS' : 'INCOMPLETE');
    }
}
