<?php

declare(strict_types=1);

use MinilmPhp\Model\MiniLM;
use MinilmPhp\Tasks\Embeddings;
use MinilmPhp\Tasks\Similarity;

// Load only the selected checkout. Both versions use the same converted weights.
function measure(string $src, string $mode): array
{
    spl_autoload_register(static function (string $class) use ($src): void {
        if (str_starts_with($class, 'MinilmPhp\\')) {
            require $src . '/' . str_replace('\\', '/', substr($class, strlen('MinilmPhp\\'))) . '.php';
        }
    });

    $status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
    if (empty($status['opcache_enabled'])) {
        throw new RuntimeException('CLI OPcache is required for all benchmark modes.');
    }
    $jit = $status['jit'] ?? [];
    $actual = empty($jit['on']) ? 'disable' : match ($jit['kind']) {
        0 => 'function',
        5 => 'tracing',
        default => 'unknown',
    };
    if ($actual !== $mode) {
        throw new RuntimeException("Requested JIT mode $mode, got $actual. Check PHP extensions and JIT support.");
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
    $pairTimes = [];
    $start = hrtime(true);
    foreach ($pairs as [$a, $b]) {
        $pairStart = hrtime(true);
        $scores[] = $similarity->compare($a, $b);
        $pairTimes[] = (hrtime(true) - $pairStart) / 1e6;
    }
    $compare = (hrtime(true) - $start) / 1e6;

    return compact('load', 'compare', 'scores', 'pairTimes');
}

if (($argv[1] ?? '') === '--worker') {
    echo json_encode(measure($argv[2], $argv[3]), JSON_THROW_ON_ERROR);
    exit;
}

function run(string $src, string $mode): array
{
    $process = proc_open([
        PHP_BINARY, '-d', 'memory_limit=1G', '-d', 'opcache.enable=1',
        // Allow OPcache to compile the freshly exported baseline immediately.
        '-d', 'opcache.file_update_protection=0', '-d', 'opcache.enable_cli=1', '-d', "opcache.jit=$mode",
        '-d', 'opcache.jit_buffer_size=128M', __FILE__, '--worker', $src, $mode,
    ], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('Benchmark worker failed.');
    }
    return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
}

putenv('XDEBUG_MODE=off');
const RUNS = 7;
$mode = null;
$refs = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($mode === null && str_starts_with($arg, '--jit=')) {
        $mode = substr($arg, 6);
    } elseif (!str_starts_with($arg, '-') && count($refs) < 2) {
        $refs[] = $arg;
    } else {
        $mode = 'invalid';
        break;
    }
}
$mode ??= 'tracing';
if (!in_array($mode, ['disable', 'function', 'tracing'], true)) {
    fwrite(STDERR, "Usage: composer benchmark-similarity -- [--jit=disable|function|tracing] [first [second]]\n");
    exit(1);
}
$revisions = [$refs[0] ?? '95b7c08eb8c676bae7af9dc18de61f9115ab0d91', $refs[1] ?? 'HEAD'];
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

// Export both snapshots before timing either one.
foreach ($revisions as $index => $revision) {
    $dir = $tmp . '/' . $index;
    $archive = $dir . '.tar';
    $git = proc_open([
        'git', 'archive', '--format=tar', '--output=' . $archive, '--', $revision, 'src',
    ], [2 => STDERR], $pipes, dirname(__DIR__));
    if (proc_close($git) !== 0) {
        fwrite(STDERR, "Cannot export $revision. Make sure the commit is available locally.\n");
        exit(1);
    }
    (new PharData($archive))->extractTo($dir);
}

printf("PHP %s | %s %s | opcache.jit=$mode | 10 uncached pairs | ms\n", PHP_VERSION, PHP_OS_FAMILY, php_uname('m'));
foreach ($revisions as $index => $revision) {
    printf("\n%s\nRun %8s", $revision, 'Load');
    for ($i = 1; $i <= 10; ++$i) {
        printf(" %8s", "Pair $i");
    }
    echo "  All pairs\n";
    $samples = [];
    for ($round = 1; $round <= RUNS; ++$round) {
        $sample = run($tmp . '/' . $index . '/src', $mode);
        $reference ??= $sample['scores'];
        foreach ($sample['scores'] as $i => $score) {
            if (!is_finite($score) || abs($reference[$i] - $score) > 1e-6) {
                throw new RuntimeException('Similarity mismatch for pair ' . ($i + 1));
            }
        }
        $samples[] = $sample;
        printf("%3d %8.2f", $round, $sample['load']);
        foreach ($sample['pairTimes'] as $time) {
            printf(" %8.2f", $time);
        }
        printf(" %10.2f\n", $sample['compare']);
    }

    foreach (['load' => 'Load', 'compare' => 'All pairs'] as $key => $label) {
        $values = array_column($samples, $key);
        sort($values, SORT_NUMERIC);
        printf("%-9s median %8.2f  min %8.2f  max %8.2f ms\n",
            $label, $values[intdiv(RUNS, 2)], $values[0], $values[RUNS - 1]);
    }
}
