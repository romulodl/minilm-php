<?php

declare(strict_types=1);

/**
 * Dependency-free test runner.
 *
 * Usage: php tests/run.php [filter]
 * Runs every public test*() method of every *Test.php class under tests/.
 */

use MinilmPhp\Tests\AssertionFailed;
use MinilmPhp\Tests\SkippedTest;
use MinilmPhp\Tests\TestCase;

require dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/TestCase.php';

// Load test helpers (MinilmPhp\Tests\...) even when Composer's autoload-dev
// section was not dumped, e.g. after `composer install --no-dev`.
spl_autoload_register(static function (string $class): void {
    $prefix = 'MinilmPhp\\Tests\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

$filter = $argv[1] ?? null;
$files = new RegexIterator(
    new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__)),
    '/Test\.php$/',
);
$paths = array_map(static fn (SplFileInfo $f) => $f->getPathname(), iterator_to_array($files, false));
sort($paths);

$passed = $failed = $skipped = $assertions = 0;
$failures = [];
$start = microtime(true);

foreach ($paths as $path) {
    $before = get_declared_classes();
    require_once $path;
    foreach (array_diff(get_declared_classes(), $before) as $class) {
        $ref = new ReflectionClass($class);
        if ($ref->isAbstract() || !$ref->isSubclassOf(TestCase::class)) {
            continue;
        }
        foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->name, 'test')) {
                continue;
            }
            $label = $ref->getShortName() . '::' . $method->name;
            if ($filter !== null && !str_contains($label, $filter)) {
                continue;
            }

            /** @var TestCase $test */
            $test = new $class();
            try {
                $test->setUp();
                $test->{$method->name}();
                $passed++;
                echo '.';
            } catch (SkippedTest $e) {
                $skipped++;
                echo 'S';
                $failures[] = "SKIP {$label}: {$e->getMessage()}";
            } catch (Throwable $e) {
                $failed++;
                echo $e instanceof AssertionFailed ? 'F' : 'E';
                $failures[] = "FAIL {$label}\n  " . str_replace("\n", "\n  ", $e->getMessage())
                    . ($e instanceof AssertionFailed ? '' : "\n  at {$e->getFile()}:{$e->getLine()}");
            } finally {
                $test->tearDown();
                $assertions += $test->assertions;
            }
        }
    }
}

echo "\n\n" . implode("\n\n", $failures) . ($failures ? "\n\n" : '');
printf(
    "%s: %d passed, %d failed, %d skipped, %d assertions (%.2fs, peak %.1f MB)\n",
    $failed ? 'FAILED' : 'OK',
    $passed,
    $failed,
    $skipped,
    $assertions,
    microtime(true) - $start,
    memory_get_peak_usage(true) / 1048576,
);
exit($failed ? 1 : 0);
