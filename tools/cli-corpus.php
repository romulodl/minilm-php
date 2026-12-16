<?php

declare(strict_types=1);

use MinilmPhp\Tokenizer\Tokenizer;

require 'vendor/autoload.php';
$tokenizer = Tokenizer::fromDirectory('models/all-minilm-l6-v2');
$words = [];
foreach (glob('docs/Stage*.md') as $file) {
    preg_match_all('/[a-z]+/', strtolower(file_get_contents($file)), $matches);
    array_push($words, ...$matches[0]);
}
$lines = $hist = [];
for ($i = 0; count($lines) < 1000 && $i < count($words); ++$i) {
    $n = count($lines);
    $size = $n % 100 === 0 ? 270 : ($n % 20 === 0 ? 62 : 4);
    $text = implode(' ', array_slice($words, $i, $size));
    if (!isset($lines[$text])) {
        $lines[$text] = true;
        $length = $tokenizer->encode($text)->length();
        $hist[$length] = ($hist[$length] ?? 0) + 1;
    }
}
if (count($lines) !== 1000 || ($hist[256] ?? 0) < 10 || array_sum(array_filter($hist, fn ($k) => $k >= 64, ARRAY_FILTER_USE_KEY)) < 50) {
    throw new RuntimeException('Corpus requirements not met');
}
ksort($hist);
$bytes = implode("\n", array_keys($lines)) . "\n";
$dir = 'docs/benchmarks/round9';
file_put_contents("$dir/corpus.txt", $bytes);
file_put_contents("$dir/corpus.json", json_encode(['sha256' => hash('sha256', $bytes), 'tokens' => $hist], JSON_PRETTY_PRINT) . "\n");
