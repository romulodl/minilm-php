<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Tasks;

use InvalidArgumentException;
use MinilmPhp\Tasks\Embeddings;
use MinilmPhp\Tasks\Similarity;
use MinilmPhp\Tests\SharedModel;
use MinilmPhp\Tests\TestCase;

/**
 * The Embeddings and Similarity services. Vector-only methods are tested on
 * hand-made data; text methods use the real model when it is available.
 */
final class TasksTest extends TestCase
{
    public function testBinaryRoundTrip(): void
    {
        $v = [0.5, -0.25, 0.125, 1.0];
        $bin = Embeddings::toBinary($v);
        $this->assertSame(16, strlen($bin));
        $this->assertSame($v, Embeddings::fromBinary($bin)); // exactly representable in float32
        $this->assertSame('', Embeddings::toBinary([]));
        $this->assertSame([], Embeddings::fromBinary(''));
        $this->assertThrows(InvalidArgumentException::class, fn () => Embeddings::fromBinary('abc'), 'multiple of 4');
    }

    public function testSimilarityMatrix(): void
    {
        $m = Similarity::matrix([[1.0, 0.0], [0.0, 2.0], [3.0, 3.0], [0.0, 0.0]]);
        $r = sqrt(0.5);
        $this->assertFloatsEqual([1.0, 0.0, $r, 0.0], $m[0], 1e-15);
        $this->assertFloatsEqual([0.0, 1.0, $r, 0.0], $m[1], 1e-15);
        $this->assertFloatsEqual([$r, $r, 1.0, 0.0], $m[2], 1e-15);
        $this->assertFloatsEqual([0.0, 0.0, 0.0, 0.0], $m[3], 0.0); // zero vector: no NaN
        $this->assertSame([], Similarity::matrix([]));
    }

    public function testSearchRanksAndLimits(): void
    {
        $corpus = [[1.0, 0.0], [0.0, 1.0], [1.0, 1.0], [1.0, 0.0]];
        $hits = Similarity::search([1.0, 0.1], $corpus);
        $this->assertSame([0, 3, 2, 1], array_column($hits, 'index')); // tie 0/3 keeps corpus order
        $this->assertSame([0, 3], array_column(Similarity::search([1.0, 0.1], $corpus, 2), 'index'));
        $this->assertSame([], Similarity::search([1.0, 0.0], $corpus, 0));
        $this->assertSame([], Similarity::search([1.0, 0.0], []));
        $this->assertThrows(InvalidArgumentException::class, fn () => Similarity::search([1.0], $corpus, -1), 'topK');
    }

    public function testEmbeddingsCacheIsLeastRecentlyUsed(): void
    {
        $this->requireModel();
        $embeddings = new Embeddings(SharedModel::model(), cacheSize: 2);

        $a = $embeddings->embed('alpha');
        $embeddings->embed('beta');
        $this->assertSame(2, $embeddings->cacheCount());
        $this->assertSame($a, $embeddings->embed('alpha'));  // hit; alpha becomes most recent
        $embeddings->embed('gamma');                          // evicts beta, not alpha
        $this->assertSame(2, $embeddings->cacheCount());

        $start = microtime(true);
        $this->assertSame($a, $embeddings->embed('alpha'));
        $this->assertTrue(microtime(true) - $start < 0.01, 'alpha must still be cached');

        $this->assertSame(0, (new Embeddings(SharedModel::model(), cacheSize: 0))->cacheCount());
        $this->assertSame(384, $embeddings->dimensions());
        $this->assertThrows(InvalidArgumentException::class, fn () => new Embeddings(SharedModel::model(), -1));
    }

    public function testEmbeddingsBinaryPreservesSimilarity(): void
    {
        $this->requireModel();
        $embeddings = new Embeddings(SharedModel::model());
        [$a, $b] = $embeddings->embedMany(['The weather is lovely today.', "It's so sunny outside!"]);

        $this->assertSame(1536, strlen(Embeddings::toBinary($a)));
        $stored = Similarity::cosine(Embeddings::fromBinary(Embeddings::toBinary($a)), Embeddings::fromBinary(Embeddings::toBinary($b)));
        $this->assertEqualsWithDelta(Similarity::cosine($a, $b), $stored, 1e-7);
    }

    public function testCompareAndRank(): void
    {
        $this->requireModel();
        $similarity = new Similarity(new Embeddings(SharedModel::model()));

        $this->assertEqualsWithDelta(0.6660, $similarity->compare('The weather is lovely today.', "It's so sunny outside!"), 5e-5);

        $docs = ['A man is riding a horse.', 'A man is eating food.', 'A monkey is playing drums.'];
        $hits = $similarity->rank('A man is eating pasta.', $docs, 2);
        $this->assertSame(2, count($hits));
        $this->assertSame(['index' => 1, 'text' => 'A man is eating food.'], ['index' => $hits[0]['index'], 'text' => $hits[0]['text']]);
        $this->assertEqualsWithDelta(0.7035, $hits[0]['score'], 5e-5);
        $this->assertTrue($hits[0]['score'] >= $hits[1]['score']);
    }

    /**
     * Skip the current test unless the converted model is available.
     */
    private function requireModel(): void
    {
        if (!SharedModel::available()) {
            $this->skip('model not converted (composer download-model && composer convert-weights)');
        }
    }
}
