<?php

declare(strict_types=1);

/**
 * Download the original all-MiniLM-L6-v2 files from Hugging Face.
 *
 * Uses only PHP streams (needs ext-openssl for HTTPS); no curl, no Python.
 * Files are written to <name>.part and renamed when complete, so an
 * interrupted download is retried on the next run instead of being kept.
 *
 * Usage:
 *   php tools/download-model.php [target-dir] [--revision=<git ref>] [--force]
 *
 *   target-dir   Where to save the files (default: models/source/all-MiniLM-L6-v2)
 *   --revision   Branch, tag or commit of the Hugging Face repo (default: main)
 *   --force      Re-download files that already exist
 *
 * Next step: php tools/convert-weights.php
 */

/** Hugging Face repository id. */
const REPO = 'sentence-transformers/all-MiniLM-L6-v2';
/** Files to fetch, relative to the repo root. model.safetensors (~87 MB) is the only large one. */
const FILES = [
    'config.json',
    'model.safetensors',
    'vocab.txt',
    'tokenizer.json',
    'tokenizer_config.json',
    'special_tokens_map.json',
    'sentence_bert_config.json',
    'modules.json',
    '1_Pooling/config.json',
];

// --- Parse command-line arguments ---
$args = array_slice($argv, 1);
$force = in_array('--force', $args, true);
$revision = 'main';
$positional = [];
foreach ($args as $arg) {
    if (str_starts_with($arg, '--revision=')) {
        $revision = substr($arg, 11);
    } elseif (!str_starts_with($arg, '--')) {
        $positional[] = $arg;
    }
}
// Relative to the current directory, so a project that installed this package
// gets the files in its own models/ folder rather than inside vendor/.
$target = rtrim($positional[0] ?? getcwd() . '/models/source/all-MiniLM-L6-v2', '/');

// Hugging Face answers /resolve/ URLs with redirects (to its CDN for large files).
$context = stream_context_create([
    'http' => [
        'follow_location' => 1,
        'max_redirects' => 10,
        'timeout' => 60,
        'user_agent' => 'minilm-php-downloader',
    ],
]);

foreach (FILES as $file) {
    $dest = "{$target}/{$file}";
    if (!$force && is_file($dest) && filesize($dest) > 0) {
        echo "skip      {$file} (exists)\n";
        continue;
    }
    if (!is_dir(dirname($dest))) {
        mkdir(dirname($dest), 0775, true);
    }

    $url = sprintf('https://huggingface.co/%s/resolve/%s/%s', REPO, rawurlencode($revision), $file);
    echo "download  {$file} ... ";
    $in = @fopen($url, 'rb', false, $context);
    if ($in === false) {
        fwrite(STDERR, "\nFailed to fetch {$url}\n");
        exit(1);
    }
    // Stream straight to disk so the 87 MB weights file never sits in memory.
    $part = "{$dest}.part";
    $out = fopen($part, 'wb');
    $bytes = stream_copy_to_stream($in, $out);
    fclose($in);
    fclose($out);
    if ($bytes === false || $bytes === 0) {
        @unlink($part);
        fwrite(STDERR, "\nEmpty download for {$file}\n");
        exit(1);
    }
    rename($part, $dest); // publish only complete files
    printf("%.1f KB\n", $bytes / 1024);
}

echo "Done: {$target}\n";
