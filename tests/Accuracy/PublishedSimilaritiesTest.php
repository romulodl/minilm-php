<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Accuracy;

use MinilmPhp\Tasks\Embeddings;
use MinilmPhp\Tasks\Similarity;
use MinilmPhp\Tests\SharedModel;
use MinilmPhp\Tests\TestCase;

/**
 * Accuracy against similarity scores produced by the original Python model.
 *
 * tests/fixtures/published-similarities.json holds 25 cosine similarities, to
 * 4 decimals, from the sentence-transformers documentation examples for
 * all-MiniLM-L6-v2. Every one must be reproduced to within rounding (±5e-5).
 */
final class PublishedSimilaritiesTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../fixtures/published-similarities.json';

    public function testReproducesEveryPublishedSimilarity(): void
    {
        if (!SharedModel::available()) {
            $this->skip('model not converted (composer download-model && composer convert-weights)');
        }
        $fixture = json_decode((string) file_get_contents(self::FIXTURE), true, 512, JSON_THROW_ON_ERROR);
        $embeddings = new Embeddings(SharedModel::model());

        $failures = [];
        $maxError = 0.0;
        foreach ($fixture['pairs'] as $pair) {
            $score = Similarity::cosine($embeddings->embed($pair['a']), $embeddings->embed($pair['b']));
            $error = abs($score - $pair['score']);
            $maxError = max($maxError, $error);
            if ($error > $fixture['tolerance']) {
                $failures[] = sprintf('%s ↔ %s: expected %.4f, got %.6f', $pair['a'], $pair['b'], $pair['score'], $score);
            }
            $this->assertions++;
        }

        fprintf(STDOUT, "\n  [%d published similarities, max |error| %.1e]\n", count($fixture['pairs']), $maxError);
        $this->assertSame(25, count($fixture['pairs']));
        $this->assertSame([], $failures, implode("\n", $failures));
    }
}
