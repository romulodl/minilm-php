<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Accuracy;

use MinilmPhp\Tensor\Vector;
use MinilmPhp\Tests\SharedModel;
use MinilmPhp\Tests\TestCase;

/**
 * Dimension-by-dimension accuracy against embeddings from the original Python model.
 *
 * Needs tests/fixtures/reference-embeddings.json, generated once at development
 * time by tools/generate-reference-embeddings.py (sentence-transformers).
 * Skipped when the fixture is absent.
 *
 * Thresholds: the reference is computed in float32 (~7 significant digits) and
 * PHP in float64, so per-dimension differences of ~1e-7 are expected; 1e-5
 * leaves a wide margin while still catching any real bug.
 */
final class ReferenceEmbeddingsTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../fixtures/reference-embeddings.json';
    private const MAX_ABS_ERROR = 1e-5;
    private const MIN_COSINE = 0.99999;

    public function testMatchesReferenceEmbeddings(): void
    {
        if (!is_file(self::FIXTURE)) {
            $this->skip('no reference embeddings (python3 tools/generate-reference-embeddings.py)');
        }
        if (!SharedModel::available()) {
            $this->skip('model not converted');
        }
        $fixture = json_decode((string) file_get_contents(self::FIXTURE), true, 512, JSON_THROW_ON_ERROR);
        $model = SharedModel::model();

        $failures = [];
        $worstAbs = 0.0;
        $worstCos = 1.0;
        foreach ($fixture['items'] as $item) {
            $php = $model->embed($item['text']);
            $ref = $item['embedding'];
            $abs = max(array_map(static fn ($a, $b) => abs($a - $b), $php, $ref));
            $cos = Vector::cosine($php, $ref);
            $worstAbs = max($worstAbs, $abs);
            $worstCos = min($worstCos, $cos);
            if ($abs > self::MAX_ABS_ERROR || $cos < self::MIN_COSINE) {
                $failures[] = sprintf('%s: max |Δ| %.2e, cosine %.8f', json_encode(mb_strimwidth($item['text'], 0, 50, '…'), JSON_UNESCAPED_UNICODE), $abs, $cos);
            }
            $this->assertions++;
        }

        fprintf(STDOUT, "\n  [%d reference embeddings: worst max |Δ| %.2e, worst cosine %.9f]\n", count($fixture['items']), $worstAbs, $worstCos);
        $this->assertSame([], $failures, implode("\n", $failures));
    }
}
