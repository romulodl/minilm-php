<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Pooling;

use InvalidArgumentException;
use MinilmPhp\Pooling\MeanPooling;
use MinilmPhp\Pooling\Normalize;
use MinilmPhp\Tensor\Matrix;
use MinilmPhp\Tensor\Vector;
use MinilmPhp\Tests\TestCase;

/**
 * Mean pooling, L2 normalisation and the Vector helpers, on hand-computed data.
 */
final class PoolingTest extends TestCase
{
    public function testMeanPoolingAveragesTokens(): void
    {
        $hidden = Matrix::fromRows([[1, 2, 3], [3, 4, 5], [5, 0, -2]]);
        $this->assertFloatsEqual([3.0, 2.0, 2.0], (new MeanPooling())->pool($hidden), 1e-15);
    }

    public function testMeanPoolingSkipsPadding(): void
    {
        $hidden = Matrix::fromRows([[1, 2], [3, 4], [100, -100], [7, 7]]);
        $pool = new MeanPooling();
        $this->assertFloatsEqual([2.0, 3.0], $pool->pool($hidden, [1, 1, 0, 0]), 1e-15);
        $this->assertFloatsEqual($pool->pool(Matrix::fromRows([[1, 2], [3, 4]])), $pool->pool($hidden, [1, 1, 0, 0]), 0.0);

        // All masked: sentence-transformers divides by max(count, 1e-9), giving zeros, not NaN.
        $this->assertFloatsEqual([0.0, 0.0], $pool->pool($hidden, [0, 0, 0, 0]), 0.0);
        $this->assertThrows(InvalidArgumentException::class, fn () => $pool->pool($hidden, [1, 1]), 'mask length');
    }

    public function testPoolingConfigValidation(): void
    {
        MeanPooling::assertSupported(['word_embedding_dimension' => 384, 'pooling_mode_mean_tokens' => true, 'pooling_mode_cls_token' => false]);
        MeanPooling::assertSupported([]);
        $this->assertThrows(InvalidArgumentException::class, fn () => MeanPooling::assertSupported(['pooling_mode_cls_token' => true]), 'pooling_mode_cls_token');
        $this->assertThrows(
            InvalidArgumentException::class,
            fn () => MeanPooling::assertSupported(['pooling_mode_mean_tokens' => true, 'pooling_mode_max_tokens' => true]),
            'pooling_mode_max_tokens',
        );
    }

    public function testNormalizeGivesUnitLength(): void
    {
        $this->assertFloatsEqual([0.6, 0.8], (new Normalize())->apply([3.0, 4.0]), 1e-15);
        $this->assertFloatsEqual([0.0, 0.0], (new Normalize())->apply([0.0, 0.0]), 0.0); // no NaN
        $this->assertEqualsWithDelta(1.0, Vector::norm((new Normalize())->apply([1e-8, -2e-8, 3e-8])), 1e-15);
    }

    public function testVectorHelpers(): void
    {
        $this->assertSame(32.0, Vector::dot([1.0, 2.0, 3.0], [4.0, 5.0, 6.0]));
        $this->assertSame(5.0, Vector::norm([3.0, 4.0]));
        $this->assertEqualsWithDelta(1.0, Vector::cosine([1.0, 2.0], [2.0, 4.0]), 1e-15);
        $this->assertEqualsWithDelta(-1.0, Vector::cosine([1.0, 0.0], [-3.0, 0.0]), 1e-15);
        $this->assertSame(0.0, Vector::cosine([1.0, 0.0], [0.0, 2.0]));
        $this->assertSame(0.0, Vector::cosine([0.0, 0.0], [1.0, 1.0]));
        $this->assertThrows(InvalidArgumentException::class, fn () => Vector::dot([1.0], [1.0, 2.0]), 'differ');
    }
}
