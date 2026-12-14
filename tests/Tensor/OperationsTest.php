<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Tensor;

use InvalidArgumentException;
use MinilmPhp\Tensor\Matrix;
use MinilmPhp\Tensor\Operations;
use MinilmPhp\Tests\TestCase;

/**
 * Matrix and Operations: hand-computed cases, properties, and the optimised
 * kernel against a naive triple loop on random data.
 */
final class OperationsTest extends TestCase
{
    public function setUp(): void
    {
        mt_srand(1234); // reproducible random matrices
    }

    public function testMatrixConstruction(): void
    {
        $m = Matrix::fromRows([[1, 2, 3], [4, 5, 6]]);
        $this->assertSame([2, 3], $m->shape());
        $this->assertSame([4.0, 5.0, 6.0], $m->row(1));
        $this->assertSame(3.0, $m->get(0, 2));
        $this->assertSame([[1.0, 2.0, 3.0], [4.0, 5.0, 6.0]], $m->toArray());

        $this->assertSame($m->toArray(), Matrix::fromFlat([1.0, 2.0, 3.0, 4.0, 5.0, 6.0], 2, 3)->toArray());
        $this->assertSame([[0.0, 0.0], [0.0, 0.0]], Matrix::zeros(2, 2)->toArray());
        $this->assertSame([0, 0], Matrix::fromRows([])->shape());
        $this->assertSame([3, 0], Matrix::fromFlat([], 3, 0)->shape());

        $this->assertThrows(InvalidArgumentException::class, fn () => Matrix::fromRows([[1, 2], [3]]), 'Row 1');
        $this->assertThrows(InvalidArgumentException::class, fn () => Matrix::fromFlat([1.0, 2.0, 3.0], 2, 2), 'Cannot shape');
        $this->assertThrows(InvalidArgumentException::class, fn () => $m->row(2), 'out of range');
        $this->assertThrows(InvalidArgumentException::class, fn () => $m->get(0, 3), 'out of range');
    }

    public function testMatmulHandComputed(): void
    {
        $a = Matrix::fromRows([[1, 2], [3, 4]]);
        $b = Matrix::fromRows([[5, 6], [7, 8]]);

        $this->assertSame([[19.0, 22.0], [43.0, 50.0]], Operations::matmul($a, $b)->toArray());
        $this->assertSame([[17.0, 23.0], [39.0, 53.0]], Operations::matmulTransposed($a, $b)->toArray());
        $this->assertSame([[17.5, 21.0], [39.5, 51.0]], Operations::linear($a, $b, [0.5, -2.0])->toArray());
    }

    public function testMatmulTransposedMatchesNaiveOnRandomShapes(): void
    {
        // Output widths around the 8-column block size exercise the blocked
        // kernel, the remainder loop, and both together.
        foreach ([[1, 1, 1], [3, 5, 7], [4, 16, 8], [5, 9, 17], [2, 384, 15], [16, 32, 16], [7, 3, 24]] as [$n, $k, $m]) {
            $a = $this->random($n, $k);
            $b = $this->random($m, $k);
            $bias = $this->random(1, $m)->row(0);

            $expected = self::naiveMatmulTransposed($a, $b, $bias);
            $actual = Operations::matmulTransposed($a, $b, $bias);
            $this->assertSame([$n, $m], $actual->shape(), "shape for [{$n},{$k}]·[{$m},{$k}]ᵀ");
            foreach ($expected as $i => $row) {
                $this->assertFloatsEqual($row, $actual->row($i), 1e-12, "row {$i} of [{$n},{$k}]·[{$m},{$k}]ᵀ");
            }
        }
    }

    public function testMatmulMatchesNaive(): void
    {
        $a = $this->random(6, 10);
        $b = $this->random(10, 13);
        $expected = self::naiveMatmulTransposed($a, Operations::transpose($b), null);
        foreach ($expected as $i => $row) {
            $this->assertFloatsEqual($row, Operations::matmul($a, $b)->row($i), 1e-12);
        }
    }

    public function testMatmulEdgeShapesAndErrors(): void
    {
        $this->assertSame([0, 4], Operations::matmulTransposed(Matrix::zeros(0, 3), $this->random(4, 3))->shape());
        $this->assertSame([[0.0, 0.0]], Operations::matmulTransposed(Matrix::zeros(1, 0), Matrix::zeros(2, 0))->toArray());

        $this->assertThrows(InvalidArgumentException::class, fn () => Operations::matmulTransposed($this->random(2, 3), $this->random(2, 4)), 'inner dimensions');
        $this->assertThrows(InvalidArgumentException::class, fn () => Operations::matmul($this->random(2, 3), $this->random(2, 3)), 'inner dimensions');
        $this->assertThrows(InvalidArgumentException::class, fn () => Operations::linear($this->random(2, 3), $this->random(4, 3), [1.0]), 'bias length');
    }

    public function testTranspose(): void
    {
        $a = Matrix::fromRows([[1, 2, 3], [4, 5, 6]]);
        $this->assertSame([[1.0, 4.0], [2.0, 5.0], [3.0, 6.0]], Operations::transpose($a)->toArray());
        $this->assertSame($a->toArray(), Operations::transpose(Operations::transpose($a))->toArray());
        $this->assertSame([3, 0], Operations::transpose(Matrix::zeros(0, 3))->shape());
    }

    public function testElementwise(): void
    {
        $a = Matrix::fromRows([[1, 2], [3, 4]]);
        $b = Matrix::fromRows([[0.5, -2], [10, 0]]);
        $this->assertSame([[1.5, 0.0], [13.0, 4.0]], Operations::add($a, $b)->toArray());
        $this->assertSame([[0.5, 1.0], [1.5, 2.0]], Operations::scale($a, 0.5)->toArray());
        $this->assertThrows(InvalidArgumentException::class, fn () => Operations::add($a, $this->random(2, 3)), 'differ');
    }

    public function testSoftmax(): void
    {
        $p = Operations::softmaxRows(Matrix::fromRows([[1, 2, 3], [0, 0, 0]]));
        $e = [exp(1), exp(2), exp(3)];
        $sum = array_sum($e);
        $this->assertFloatsEqual([$e[0] / $sum, $e[1] / $sum, $e[2] / $sum], $p->row(0), 1e-15);
        $this->assertFloatsEqual([1 / 3, 1 / 3, 1 / 3], $p->row(1), 1e-15);

        // Stable for huge scores (naive exp(1000) would overflow to INF).
        $big = Operations::softmaxRows(Matrix::fromRows([[1000, 1001, 1002]]));
        $this->assertFloatsEqual($p->row(0), $big->row(0), 1e-15);

        // Rows of random data sum to 1.
        foreach (Operations::softmaxRows(Operations::scale($this->random(5, 9), 20.0))->toArray() as $row) {
            $this->assertEqualsWithDelta(1.0, array_sum($row), 1e-14);
        }
    }

    public function testMaskedSoftmaxIgnoresPadding(): void
    {
        $scores = Matrix::fromRows([[1, 2, 3, 99], [0, 5, 0, -7]]);
        $masked = Operations::softmaxRows($scores, [1, 1, 1, 0]);
        $unpadded = Operations::softmaxRows(Matrix::fromRows([[1, 2, 3], [0, 5, 0]]));

        foreach ([0, 1] as $i) {
            $this->assertSame(0.0, $masked->get($i, 3), 'masked column is exactly 0');
            $this->assertFloatsEqual($unpadded->row($i), array_slice($masked->row($i), 0, 3), 1e-15);
        }
        $this->assertThrows(InvalidArgumentException::class, fn () => Operations::softmaxRows($scores, [1, 1]), 'mask length');
        $this->assertThrows(InvalidArgumentException::class, fn () => Operations::softmaxRows($scores, [0, 0, 0, 0]), 'every column');
    }

    public function testLayerNorm(): void
    {
        // Hand-computed: mean 2.5, population variance 1.25.
        $y = Operations::layerNorm(Matrix::fromRows([[1, 2, 3, 4]]), [1, 1, 1, 1], [0, 0, 0, 0], 0.0);
        $s = sqrt(1.25);
        $this->assertFloatsEqual([-1.5 / $s, -0.5 / $s, 0.5 / $s, 1.5 / $s], $y->row(0), 1e-15);

        // With unit gamma and zero beta, every row has mean 0 and variance 1.
        $n = 384;
        $out = Operations::layerNorm(Operations::scale($this->random(4, $n), 50.0), array_fill(0, $n, 1.0), array_fill(0, $n, 0.0));
        foreach ($out->toArray() as $row) {
            $mean = array_sum($row) / $n;
            $var = array_sum(array_map(static fn ($v) => ($v - $mean) ** 2, $row)) / $n;
            $this->assertEqualsWithDelta(0.0, $mean, 1e-14);
            $this->assertEqualsWithDelta(1.0, $var, 1e-12);
        }

        // Gamma scales and beta shifts each feature.
        $g = Operations::layerNorm(Matrix::fromRows([[1, 3]]), [2, 3], [10, 20]);
        $this->assertFloatsEqual([8.0, 23.0], $g->row(0), 1e-9);

        $this->assertThrows(InvalidArgumentException::class, fn () => Operations::layerNorm($this->random(1, 3), [1.0], [0.0, 0.0, 0.0]));
    }

    public function testSliceAndConcatColumnsRoundTrip(): void
    {
        $a = $this->random(3, 12);
        $heads = [];
        for ($h = 0; $h < 4; $h++) {
            $heads[] = Operations::sliceColumns($a, $h * 3, 3);
        }
        $this->assertSame([3, 3], $heads[2]->shape());
        $this->assertSame(array_slice($a->row(1), 6, 3), $heads[2]->row(1));
        $this->assertSame($a->toArray(), Operations::concatColumns($heads)->toArray());

        $this->assertThrows(InvalidArgumentException::class, fn () => Operations::sliceColumns($a, 10, 3), 'outside');
        $this->assertThrows(InvalidArgumentException::class, fn () => Operations::concatColumns([]), 'nothing');
        $this->assertThrows(InvalidArgumentException::class, fn () => Operations::concatColumns([$a, $this->random(2, 2)]), 'row counts');
    }

    public function testInputsAreNotModified(): void
    {
        $a = $this->random(3, 8);
        $before = $a->toArray();
        Operations::matmulTransposed($a, $a, array_fill(0, 3, 1.0));
        Operations::softmaxRows($a);
        Operations::layerNorm($a, array_fill(0, 8, 1.0), array_fill(0, 8, 0.0));
        $this->assertSame($before, $a->toArray());
    }

    /**
     * Random matrix with entries uniform in [−1, 1].
     *
     * @param int $rows Number of rows.
     * @param int $cols Number of columns.
     *
     * @return Matrix Random matrix.
     */
    private function random(int $rows, int $cols): Matrix
    {
        $data = [];
        for ($i = 0; $i < $rows; $i++) {
            $row = [];
            for ($j = 0; $j < $cols; $j++) {
                $row[] = mt_rand() / mt_getrandmax() * 2 - 1;
            }
            $data[] = $row;
        }

        return new Matrix($data, $rows, $cols);
    }

    /**
     * Textbook triple loop, used as the reference for the optimised kernel.
     *
     * @param Matrix           $a    Shape [n, k].
     * @param Matrix           $b    Shape [m, k].
     * @param list<float>|null $bias Length m, or null.
     *
     * @return list<list<float>> A · Bᵀ + bias, shape [n, m].
     */
    private static function naiveMatmulTransposed(Matrix $a, Matrix $b, ?array $bias): array
    {
        $out = [];
        for ($i = 0; $i < $a->rows; $i++) {
            for ($j = 0; $j < $b->rows; $j++) {
                $s = $bias[$j] ?? 0.0;
                for ($k = 0; $k < $a->cols; $k++) {
                    $s += $a->data[$i][$k] * $b->data[$j][$k];
                }
                $out[$i][$j] = $s;
            }
        }

        return $out;
    }
}
