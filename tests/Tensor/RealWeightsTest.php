<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Tensor;

use MinilmPhp\Model\ModelLoader;
use MinilmPhp\Tensor\Matrix;
use MinilmPhp\Tensor\Operations;
use MinilmPhp\Tests\TestCase;

/**
 * Tensor operations on the real all-MiniLM-L6-v2 weights.
 */
final class RealWeightsTest extends TestCase
{
    private const MODEL_DIR = __DIR__ . '/../../models/all-minilm-l6-v2';

    private ModelLoader $model;

    public function setUp(): void
    {
        if (!is_file(self::MODEL_DIR . '/weights.php')) {
            $this->skip('model not converted (composer download-model && composer convert-weights)');
        }
        $this->model = ModelLoader::load(self::MODEL_DIR);
    }

    public function testLoaderReturnsMatricesAndVectors(): void
    {
        $w = $this->model->matrix('encoder.layer.0.intermediate.dense.weight');
        $this->assertSame([1536, 384], $w->shape());
        $this->assertSame(array_slice($this->model->floats('encoder.layer.0.intermediate.dense.weight'), 384, 384), $w->row(1));
        $this->assertSame(1536, count($this->model->vector('encoder.layer.0.intermediate.dense.bias')));

        $emb = $this->model->rowsMatrix('embeddings.word_embeddings.weight', [101, 7592, 102]);
        $this->assertSame([3, 384], $emb->shape());
        $this->assertSame($this->model->row('embeddings.word_embeddings.weight', 7592), $emb->row(1));

        $this->assertThrows(\InvalidArgumentException::class, fn () => $this->model->matrix('embeddings.LayerNorm.bias'), 'not a 2-D');
        $this->assertThrows(\InvalidArgumentException::class, fn () => $this->model->vector('embeddings.LayerNorm'), 'not found');
    }

    public function testEmbeddingStageProducesNormalisedRows(): void
    {
        // "[CLS] hello world [SEP]": word + position + token-type embeddings, then LayerNorm.
        $ids = [101, 7592, 2088, 102];
        $x = Operations::add(
            Operations::add(
                $this->model->rowsMatrix('embeddings.word_embeddings.weight', $ids),
                $this->model->rowsMatrix('embeddings.position_embeddings.weight', [0, 1, 2, 3]),
            ),
            $this->model->rowsMatrix('embeddings.token_type_embeddings.weight', [0, 0, 0, 0]),
        );
        $y = Operations::layerNorm(
            $x,
            $this->model->vector('embeddings.LayerNorm.weight'),
            $this->model->vector('embeddings.LayerNorm.bias'),
            $this->model->config()->layerNormEps,
        );

        // Undo gamma/beta: what remains must have mean 0 and variance 1 per row.
        $gamma = $this->model->vector('embeddings.LayerNorm.weight');
        $beta = $this->model->vector('embeddings.LayerNorm.bias');
        foreach ($y->toArray() as $row) {
            $z = array_map(static fn ($v, $g, $b) => ($v - $b) / $g, $row, $gamma, $beta);
            $mean = array_sum($z) / 384;
            $var = array_sum(array_map(static fn ($v) => ($v - $mean) ** 2, $z)) / 384;
            $this->assertEqualsWithDelta(0.0, $mean, 1e-9);
            $this->assertEqualsWithDelta(1.0, $var, 1e-9);
        }
    }

    public function testBlockedKernelMatchesNaiveOnRealWeights(): void
    {
        $w = $this->model->matrix('encoder.layer.0.intermediate.dense.weight');
        $b = $this->model->vector('encoder.layer.0.intermediate.dense.bias');
        $x = $this->model->rowsMatrix('embeddings.word_embeddings.weight', [101, 7592, 2088, 102, 1996]);

        $y = Operations::linear($x, $w, $b);
        $this->assertSame([5, 1536], $y->shape());
        foreach ([0, 2, 4] as $i) {
            foreach ([0, 7, 8, 777, 1535] as $j) {
                $expected = $b[$j];
                foreach ($x->row($i) as $k => $v) {
                    $expected += $v * $w->get($j, $k);
                }
                $this->assertEqualsWithDelta($expected, $y->get($i, $j), 1e-12, "y[{$i}][{$j}]");
            }
        }
    }

    public function testEncoderWeightsAsMatrices(): void
    {
        $before = memory_get_usage();
        $weights = [];
        foreach ($this->model->names() as $name) {
            if ($name === 'embeddings.word_embeddings.weight') {
                continue;
            }
            $weights[$name] = count($this->model->shape($name)) === 2 ? $this->model->matrix($name) : $this->model->vector($name);
        }
        $mb = (memory_get_usage() - $before) / 1048576;
        fprintf(STDOUT, "\n  [encoder weights as Matrix rows: %.0f MB]\n", $mb);

        $this->assertTrue($weights['encoder.layer.5.output.dense.weight'] instanceof Matrix);
        // 384-wide rows get 512 slots + an 8-byte header, which spills into a third 4 KiB page
        // (~32 bytes per float); see docs/Stage03.md for the measured alternatives.
        $this->assertTrue($mb < 360, sprintf('encoder weights used %.0f MB', $mb));
    }
}
