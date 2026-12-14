<?php

declare(strict_types=1);

namespace MinilmPhp\Tests;

use RuntimeException;
use Throwable;

/**
 * Minimal assertion base class so the test suite needs no external packages.
 * Run with: composer test   (or php tests/run.php [filter])
 */
abstract class TestCase
{
    public int $assertions = 0;

    /** @var list<string> */
    private array $tempPaths = [];

    public function setUp(): void
    {
    }

    public function tearDown(): void
    {
        foreach (array_reverse($this->tempPaths) as $path) {
            self::removePath($path);
        }
        $this->tempPaths = [];
    }

    protected function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/minilm-php-test-' . bin2hex(random_bytes(6));
        mkdir($dir, 0775, true);
        $this->tempPaths[] = $dir;

        return $dir;
    }

    protected function skip(string $reason): never
    {
        throw new SkippedTest($reason);
    }

    protected function assertTrue(bool $condition, string $message = 'Expected true'): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new AssertionFailed($message);
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new AssertionFailed(trim($message . "\nExpected: " . self::export($expected)
                . "\nActual:   " . self::export($actual)));
        }
    }

    protected function assertEqualsWithDelta(float $expected, float $actual, float $delta, string $message = ''): void
    {
        $this->assertions++;
        if (is_nan($expected) ? !is_nan($actual) : abs($expected - $actual) > $delta) {
            throw new AssertionFailed(trim("{$message}\nExpected {$expected} ± {$delta}, got {$actual}"));
        }
    }

    /**
     * @param list<float> $expected
     * @param list<float> $actual
     */
    protected function assertFloatsEqual(array $expected, array $actual, float $delta = 0.0, string $message = ''): void
    {
        $this->assertSame(count($expected), count($actual), "{$message} (length)");
        foreach ($expected as $i => $value) {
            if (abs($value - $actual[$i]) > $delta) {
                throw new AssertionFailed(trim("{$message}\nIndex {$i}: expected {$value}, got {$actual[$i]}"));
            }
        }
    }

    /**
     * @param class-string<Throwable> $class
     */
    protected function assertThrows(string $class, callable $fn, ?string $messageContains = null): void
    {
        $this->assertions++;
        try {
            $fn();
        } catch (Throwable $e) {
            if (!$e instanceof $class) {
                throw new AssertionFailed("Expected {$class}, got " . $e::class . ": {$e->getMessage()}");
            }
            if ($messageContains !== null && !str_contains($e->getMessage(), $messageContains)) {
                throw new AssertionFailed("Exception message '{$e->getMessage()}' lacks '{$messageContains}'");
            }

            return;
        }
        throw new AssertionFailed("Expected {$class} to be thrown");
    }

    private static function export(mixed $value): string
    {
        return is_scalar($value) || $value === null ? var_export($value, true) : json_encode($value);
    }

    private static function removePath(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    self::removePath("{$path}/{$entry}");
                }
            }
            rmdir($path);
        } elseif (file_exists($path)) {
            unlink($path);
        }
    }
}

final class AssertionFailed extends RuntimeException
{
}

final class SkippedTest extends RuntimeException
{
}
