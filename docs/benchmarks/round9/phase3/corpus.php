<?php
use MinilmPhp\Tokenizer\Tokenizer;
require 'vendor/autoload.php';
$t = Tokenizer::fromDirectory('models/all-minilm-l6-v2');
$words = $seen = [];
foreach (glob('docs/Stage*.md') as $file) {
    preg_match_all('/[a-z]+/', strtolower(file_get_contents($file)), $matches);
    array_push($words, ...$matches[0]);
}
for ($i = 0; count($seen) < 4000; ++$i) {
    $n = count($seen);
    $size = $n % 100 === 0 ? 270 : ($n % 20 === 0 ? 62 : 4);
    if ($i + $size > count($words)) throw new RuntimeException('Insufficient text');
    $seen[implode(' ', array_slice($words, $i, $size))] = true;
}
if (isset($seen['How does the encoder work?'])) throw new RuntimeException('Query collision');
foreach (array_chunk(array_keys($seen), 2000) as $i => $lines) {
    $hist = [];
    foreach ($lines as $line) {
        $len = $t->encode($line)->length();
        $hist[$len] = ($hist[$len] ?? 0) + 1;
    }
    ksort($hist);
    $file = $i ? 'B.txt' : 'A.txt';
    fwrite(fopen($argv[1].'/'.$file, 'x'), implode("\n", $lines)."\n");
    echo json_encode([$file, hash_file('sha256', $argv[1].'/'.$file), $hist]), "\n";
}
