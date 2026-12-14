<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Tensor;

use MinilmPhp\Tensor\Activation;
use MinilmPhp\Tensor\Matrix;
use MinilmPhp\Tests\TestCase;

/**
 * erf() and the exact GELU against published high-precision values.
 */
final class ActivationTest extends TestCase
{
    public function testErfKnownValues(): void
    {
        // Reference values to 16 significant digits (Abramowitz & Stegun / mpmath).
        // [x, erf(x)] pairs; a list, because PHP would truncate float array keys to integers.
        $cases = [
            [0.0, 0.0],
            [0.1, 0.1124629160182849],
            [0.5, 0.5204998778130465],
            [1.0, 0.8427007929497149],
            [1.5, 0.9661051464753108],
            [2.0, 0.9953222650189527],
            [2.5, 0.9995930479825550],
            [3.0, 0.9999779095030014],
            [4.0, 0.9999999845827421],
        ];
        foreach ($cases as [$x, $erf]) {
            $this->assertEqualsWithDelta($erf, Activation::erf($x), 1e-15, "erf({$x})");
            $this->assertEqualsWithDelta(-$erf, Activation::erf(-$x), 1e-15, "erf(-{$x}) is odd");
        }
    }

    public function testErfTailUsesContinuedFractionAccurately(): void
    {
        // 1 − erf(x) = erfc(x); check the tail where only a few digits of erf differ from 1.
        $this->assertEqualsWithDelta(4.069520174449590e-04, 1 - Activation::erf(2.5), 1e-16);
        $this->assertEqualsWithDelta(2.209049699858544e-05, 1 - Activation::erf(3.0), 1e-16);
        $this->assertEqualsWithDelta(1.541725790028002e-08, 1 - Activation::erf(4.0), 1e-16);
        $this->assertSame(1.0, Activation::erf(6.0));
        $this->assertSame(-1.0, Activation::erf(-40.0));
        $this->assertTrue(is_nan(Activation::erf(NAN)));
    }

    public function testErfIsContinuousAtTheSwitchPoint(): void
    {
        // The series and the continued fraction must agree where they hand over.
        $below = Activation::erf(2.5 - 1e-12);
        $above = Activation::erf(2.5);
        $this->assertEqualsWithDelta($below, $above, 1e-14);

        // Monotonic increase across a fine grid spanning both methods.
        $prev = -1.0;
        for ($x = -6.0; $x <= 6.0; $x += 0.01) {
            $v = Activation::erf($x);
            $this->assertTrue($v >= $prev, "erf must be non-decreasing at {$x}");
            $prev = $v;
        }
    }

    public function testReferenceErfKnownValues(): void
    {
        $this->assertEqualsWithDelta(0.8427007929497149, Activation::erfReference(1.0), 1e-15);
        $this->assertEqualsWithDelta(2.209049699858544e-05, 1 - Activation::erfReference(3.0), 1e-16);
        $this->assertSame(1.0, Activation::erfReference(7.0));
        $this->assertTrue(is_nan(Activation::erfReference(NAN)));
    }

    public function testFastErfMatchesReference(): void
    {
        // Grid points, midpoints between them (largest Taylor step, |d| = 1/64),
        // and points just inside the table edges.
        $xs = [0.0, 1e-300, 5.9999999, -5.9999999, 6.0 - 1 / 64];
        for ($i = 0; $i < 192; $i++) {
            $xs[] = $i / 32;
            $xs[] = $i / 32 + 1 / 64;
            $xs[] = -($i / 32 + 1 / 64 - 1e-9);
        }
        mt_srand(99);
        for ($i = 0; $i < 2000; $i++) {
            $xs[] = mt_rand() / mt_getrandmax() * 14 - 7;
        }
        foreach ($xs as $x) {
            $this->assertEqualsWithDelta(Activation::erfReference($x), Activation::erf($x), 2e-14, "erf({$x})");
        }
    }

    public function testGeluKnownValues(): void
    {
        // gelu(x) = x · Φ(x), with Φ the standard normal CDF.
        $this->assertSame(0.0, Activation::geluValue(0.0));
        $this->assertEqualsWithDelta(0.8413447460685429, Activation::geluValue(1.0), 1e-15);
        $this->assertEqualsWithDelta(-0.15865525393145707, Activation::geluValue(-1.0), 1e-15);
        $this->assertEqualsWithDelta(1.9544997361036416, Activation::geluValue(2.0), 1e-15);
        $this->assertEqualsWithDelta(-0.04550026389635842, Activation::geluValue(-2.0), 1e-15);
        $this->assertEqualsWithDelta(10.0, Activation::geluValue(10.0), 1e-15);   // ≈ identity for large x
        $this->assertEqualsWithDelta(0.0, Activation::geluValue(-10.0), 1e-15);   // ≈ 0 for very negative x
    }

    public function testGeluMatrixMatchesScalar(): void
    {
        $m = Matrix::fromRows([[-3, -0.5, 0, 0.5], [1, 2.75, -1.25, 7]]);
        $out = Activation::gelu($m);
        $this->assertSame([2, 4], $out->shape());
        foreach ($m->toArray() as $i => $row) {
            foreach ($row as $j => $v) {
                $this->assertSame(Activation::geluValue($v), $out->get($i, $j));
            }
        }
    }
}
