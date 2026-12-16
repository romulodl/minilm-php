<?php

declare(strict_types=1);

// Run from the tree under test. The driver and reference live in the candidate tree.
function runCommand(array $command, string $input): array
{
    $pipes = [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']];
    $offset = 0;
    $data = [1 => '', 2 => ''];
    $start = hrtime(true);
    $proc = proc_open($command, $pipes, $io);
    if (!$proc) {
        throw new RuntimeException('Cannot launch child');
    }
    foreach ($io as $stream) {
        stream_set_blocking($stream, false);
    }
    while ($io) {
        if (isset($io[0]) && $offset === strlen($input)) {
            fclose($io[0]);
            unset($io[0]);
            if (!$io) {
                break;
            }
        }
        $read = array_intersect_key($io, $data);
        $write = isset($io[0]) ? [$io[0]] : [];
        $except = null;
        if (!stream_select($read, $write, $except, 120)) {
            proc_terminate($proc);
            throw new RuntimeException('Pipe failure or timeout');
        }
        foreach ($read as $key => $stream) {
            $chunk = fread($stream, 65536);
            if ($chunk === false) {
                throw new RuntimeException('Pipe read failed');
            }
            $data[$key] .= $chunk;
            if (feof($stream)) {
                fclose($stream);
                unset($io[$key]);
            }
        }
        if ($write) {
            $written = @fwrite($io[0], substr($input, $offset, 8192));
            if ($written === false || (!$written && feof($io[0]))) {
                fclose($io[0]);
                unset($io[0]);
            } else {
                $offset += $written;
            }
        }
    }
    $exit = proc_close($proc);
    $ms = (hrtime(true) - $start) / 1e6;
    if ($exit !== 0 || $offset !== strlen($input) || $data[2] !== '') {
        throw new RuntimeException("Child exit $exit: " . $data[2]);
    }
    return [$ms, $data[1]];
}

[, $label, $checks] = $argv;
$diagnostic = str_starts_with($label, 'diag');
$reference = str_ends_with($label, 'r7');
if (PHP_VERSION !== ($diagnostic ? '8.5.13' : '8.4.28') || getenv('XDEBUG_MODE') !== 'off'
    || !opcache_get_status(false)['jit']['on']) {
    throw new RuntimeException('Wrong runtime');
}
$php = [PHP_BINARY, '-d', 'memory_limit=1G', '-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=tracing', '-d', 'opcache.jit_buffer_size=128M'];
$embed = [...$php, $reference ? __DIR__ . '/cli-reference.php' : 'bin/minilm-embed'];
$short = ['Hello!', 'How can I reset my password?', 'Café near the station', 'A dog runs.', 'My parcel has not arrived yet.', 'The weather is lovely today.',
    'When the last train left the station, the passengers who had missed it walked down to the river to find a bus that could take them home before midnight.'];
$dir = dirname(__DIR__) . '/docs/benchmarks/round9';
$bulk = file_get_contents("$dir/corpus.txt");
if (hash('sha256', $bulk) !== json_decode(file_get_contents("$dir/corpus.json"), true)['sha256'] || count(array_unique(explode("\n", rtrim($bulk)))) !== 1000) {
    throw new RuntimeException('Bad corpus');
}
$series = [
    'startup' => [[...$php, '-r', ''], ['']],
    'load' => [[...$php, '-r', 'require "vendor/autoload.php"; $m=MinilmPhp\Model\MiniLM::load("models/all-minilm-l6-v2");'], ['']],
    'W1' => [$embed, array_map(fn ($s) => "$s\n", $short)],
];
if (!$diagnostic) {
    $series['W2'] = [$embed, [implode("\n", $short) . "\n"]];
    $series['W3'] = [$embed, [$bulk]];
}
$expected = is_file($checks) ? json_decode(file_get_contents($checks), true, flags: JSON_THROW_ON_ERROR) : [];
foreach ($series as $name => [$command, $inputs]) {
    for ($i = 0; $i <= 10; ++$i) {
        $total = $count = 0;
        $bytes = '';
        foreach ($inputs as $input) {
            [$ms, $out] = runCommand($command, $input);
            $total += $ms;
            $n = substr_count($input, "\n");
            if (substr_count($out, "\n") !== $n || ($n ? !str_ends_with($out, "\n") : $out !== '')) {
                throw new RuntimeException("$name output count");
            }
            $count += $n;
            $bytes .= $out;
        }
        $hash = hash('sha256', $bytes);
        if ($count === 7) {
            $vectors = array_map(fn ($line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR), explode("\n", trim($bytes)));
            $batches = [[$vectors[0]], array_slice($vectors, 1, 2), array_slice($vectors, 3)];
            if (hash('sha256', serialize($batches)) !== '3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57') {
                throw new RuntimeException('Seven-vector mismatch');
            }
        }
        if ($label === 'A-r7' && !$i) {
            $expected[$count] = $hash;
            file_put_contents($checks, json_encode($expected) . "\n");
        }
        if ($hash !== ($expected[$count] ?? null)) {
            throw new RuntimeException("$name hash mismatch: $hash");
        }
        if ($i) {
            echo json_encode(["$label-$name", $total, $count, 1, $hash]), "\n";
        }
    }
}
