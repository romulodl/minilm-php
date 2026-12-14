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
    /** Number of assertions made by this test; summed by the runner. */
    public int $assertions = 0;

    /** @var list<string> Temporary directories to delete in tearDown(). */
    private array $tempPaths = [];

    /**
     * Runs before each test method. Override to build fixtures.
     */
    public function setUp(): void
    {
    }

    /**
     * Runs after each test method, even when it fails: deletes temporary directories.
     */
    public function tearDown(): void
    {
        foreach (array_reverse($this->tempPaths) as $path) {
            self::removePath($path);
        }
        $this->tempPaths = [];
    }

    /**
     * Create an empty temporary directory that is deleted after the test.
     *
     * @return string Absolute path, without trailing slash.
     */
    protected function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/minilm-php-test-' . bin2hex(random_bytes(6));
        mkdir($dir, 0775, true);
        $this->tempPaths[] = $dir;

        return $dir;
    }

    /**
     * Stop the current test and report it as skipped.
     *
     * @param string $reason Shown in the runner output.
     *
     * @return never Always throws SkippedTest.
     */
    protected function skip(string $reason): never
    {
        throw new SkippedTest($reason);
    }

    /**
     * Assert that a condition holds.
     *
     * @param bool   $condition Value under test.
     * @param string $message   Failure message.
     */
    protected function assertTrue(bool $condition, string $message = 'Expected true'): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new AssertionFailed($message);
        }
    }

    /**
     * Assert strict equality (===): same type and value, arrays in the same order.
     *
     * @param mixed  $expected Expected value.
     * @param mixed  $actual   Actual value.
     * @param string $message  Context prepended to the failure message.
     */
    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new AssertionFailed(trim($message . "\nExpected: " . self::export($expected)
                . "\nActual:   " . self::export($actual)));
        }
    }

    /**
     * Assert that two floats differ by at most $delta. NaN only equals NaN.
     *
     * @param float  $expected Expected value.
     * @param float  $actual   Actual value.
     * @param float  $delta    Maximum allowed absolute difference.
     * @param string $message  Context prepended to the failure message.
     */
    protected function assertEqualsWithDelta(float $expected, float $actual, float $delta, string $message = ''): void
    {
        $this->assertions++;
        if (is_nan($expected) ? !is_nan($actual) : abs($expected - $actual) > $delta) {
            throw new AssertionFailed(trim("{$message}\nExpected {$expected} ± {$delta}, got {$actual}"));
        }
    }

    /**
     * Assert that two float lists have the same length and agree element-wise within $delta.
     *
     * @param list<float> $expected Expected values.
     * @param list<float> $actual   Actual values.
     * @param float       $delta    Maximum allowed absolute difference per element (0.0 = exact).
     * @param string      $message  Context prepended to the failure message.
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
     * Assert that calling $fn throws an exception of the given class.
     *
     * @param class-string<Throwable> $class           Expected exception class (subclasses also match).
     * @param callable(): mixed       $fn              Code expected to throw.
     * @param string|null             $messageContains Substring the exception message must contain, or null.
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

    /**
     * Render a value for failure messages: scalars via var_export, everything else as JSON.
     *
     * @param mixed $value Value to render.
     *
     * @return string Printable representation.
     */
    private static function export(mixed $value): string
    {
        return is_scalar($value) || $value === null ? var_export($value, true) : json_encode($value);
    }

    /**
     * Delete a file, or a directory and everything in it. Symlinks are removed, not followed.
     *
     * @param string $path File or directory to delete.
     */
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

/**
 * Thrown by a failed assertion; the runner reports it as F.
 */
final class AssertionFailed extends RuntimeException
{
}

/**
 * Thrown by TestCase::skip(); the runner reports it as S.
 */
final class SkippedTest extends RuntimeException
{
}
