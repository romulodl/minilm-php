<?php

declare(strict_types=1);

use MinilmPhp\Model\MiniLM;
use MinilmPhp\Tasks\Embeddings;
use MinilmPhp\Tasks\Similarity;

// Load only the selected checkout. Both versions use the same converted weights.
function measure(string $src): array
{
    spl_autoload_register(static function (string $class) use ($src): void {
        if (str_starts_with($class, 'MinilmPhp\\')) {
            require $src . '/' . str_replace('\\', '/', substr($class, strlen('MinilmPhp\\'))) . '.php';
        }
    });

    $jit = function_exists('opcache_get_status') ? opcache_get_status(false)['jit'] ?? [] : [];
    if (empty($jit['on']) || $jit['kind'] !== 5) {
        throw new RuntimeException('Tracing JIT is not active. Check OPcache and disable conflicting extensions.');
    }

    $start = hrtime(true);
    $model = MiniLM::load(dirname(__DIR__) . '/models/all-minilm-l6-v2');
    $load = (hrtime(true) - $start) / 1e6;
    $similarity = new Similarity(new Embeddings($model));

    // Fixed pairs with varied lengths and meanings. Each text appears only once.
    $pairs = [
        ['Where is my order?', 'How can I track my package?'],
        ['I forgot my password.', 'How do I reset my password?'],
        ['Is parking free?', 'How much does breakfast cost?'],
        ['The train was delayed by heavy snow.', 'A snowstorm disrupted rail service this morning.'],
        ['Can I bring my dog on the bus?', 'Are pets allowed on public transport?'],
        ['I want to cancel my subscription.', 'How do I renew my membership for another year?'],
        ['My laptop shuts down when I unplug it.', 'The battery only lasts a few minutes after a full charge.'],
        ['The pharmacy closes at six on weekdays.', 'The library stays open until nine on Thursdays.'],
        [
            'I was charged twice for the same order, but I only received one confirmation email.',
            'How do I get a refund for a duplicate payment?',
        ],
        [
            'Our flight lands after midnight. Will someone be at the front desk when we arrive?',
            'Do I need to let the hotel know in advance if I plan to check in late?',
        ],
    ];
    $scores = [];
    $start = hrtime(true);
    foreach ($pairs as [$a, $b]) {
        $scores[] = $similarity->compare($a, $b);
    }
    $compare = (hrtime(true) - $start) / 1e6;

    return compact('load', 'compare', 'scores');
}

if (($argv[1] ?? '') === '--worker') {
    echo json_encode(measure($argv[2]), JSON_THROW_ON_ERROR);
    exit;
}

function run(string $src): array
{
    $process = proc_open([
        PHP_BINARY, '-d', 'memory_limit=1G', '-d', 'opcache.enable=1',
        // Allow OPcache to compile the freshly exported baseline immediately.
        '-d', 'opcache.file_update_protection=0', '-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=tracing',
        '-d', 'opcache.jit_buffer_size=128M', __FILE__, '--worker', $src,
    ], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('Benchmark worker failed.');
    }
    return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
}

function medianOfThree(array $values): float
{
    sort($values, SORT_NUMERIC);
    return $values[1];
}

putenv('XDEBUG_MODE=off');
$versions = ['current' => dirname(__DIR__) . '/src'];
// Export only the baseline source, without touching the working tree or index.
$revision = $argv[1] ?? '95b7c08eb8c676bae7af9dc18de61f9115ab0d91';
$tmp = sys_get_temp_dir() . '/minilm-' . bin2hex(random_bytes(12));
if (!mkdir($tmp, 0700)) {
    exit(1);
}
register_shutdown_function(static function () use ($tmp): void {
    $files = new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($files, RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        if ($file->isDir() && !$file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($tmp);
});

$archive = $tmp . '/base.tar';
$git = proc_open([
    'git', 'archive', '--format=tar', '--output=' . $archive, '--', $revision, 'src',
], [2 => STDERR], $pipes, dirname(__DIR__));
if (proc_close($git) !== 0) {
    fwrite(STDERR, "Cannot export $revision. Make sure the commit is available locally.\n");
    exit(1);
}
(new PharData($archive))->extractTo($tmp);
$versions = ['base' => $tmp . '/src'] + $versions;
printf("Base: %s | Current: working directory\n", $revision);

printf("PHP %s | %s %s | tracing JIT 128M | 10 uncached pairs | ms\n", PHP_VERSION, PHP_OS_FAMILY, php_uname('m'));
$results = [];
for ($round = 1; $round <= 3; ++$round) {
    foreach ($round === 2 ? array_reverse($versions) : $versions as $name => $src) {
        $sample = run($src);
        $reference ??= $sample['scores'];
        foreach ($sample['scores'] as $i => $score) {
            if (!is_finite($score) || abs($reference[$i] - $score) > 1e-6) {
                throw new RuntimeException("Similarity mismatch for pair $i");
            }
        }
        $results[$name][] = $sample;
        printf("%d %-7s load %8.2f  compare %8.2f\n", $round, $name, $sample['load'], $sample['compare']);
    }
}
foreach ($results as $name => $samples) {
    $load = medianOfThree(array_column($samples, 'load'));
    $times[$name] = medianOfThree(array_column($samples, 'compare'));
    printf("Median %-7s load %8.2f  compare %8.2f\n", $name, $load, $times[$name]);
}
printf("Comparison speedup: %.2fx\n", $times['base'] / $times['current']);
