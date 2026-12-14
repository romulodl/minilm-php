<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Model;

use MinilmPhp\Model\MiniLM;
use MinilmPhp\Tensor\Vector;
use MinilmPhp\Tests\SharedModel;
use MinilmPhp\Tests\TestCase;

/**
 * The complete text → embedding model on the real weights.
 */
final class MiniLMTest extends TestCase
{
    private MiniLM $model;

    public function setUp(): void
    {
        if (!SharedModel::available()) {
            $this->skip('model not converted (composer download-model && composer convert-weights)');
        }
        $this->model = SharedModel::model();
    }

    public function testConfiguration(): void
    {
        $this->assertSame(384, $this->model->dimensions());
        $this->assertSame(256, $this->model->maxLength());
        $this->assertTrue($this->model->normalizes(), 'modules.json lists Normalize');
    }

    public function testEmbeddingIsUnitLength384Vector(): void
    {
        $v = $this->model->embed('The weather is lovely today.');
        $this->assertSame(384, count($v));
        $this->assertTrue(array_is_list($v));
        $this->assertEqualsWithDelta(1.0, Vector::norm($v), 1e-12);
        $this->assertSame($v, $this->model->embed('The weather is lovely today.')); // deterministic
    }

    public function testEmbeddingEqualsPooledEncoderOutput(): void
    {
        // embed() = normalize(mean over tokens of encoder output), computed here step by step.
        $text = 'Mean pooling check.';
        $hidden = $this->model->encoder()->encode($this->model->tokenizer()->encode($text));
        $mean = array_fill(0, 384, 0.0);
        foreach ($hidden->data as $row) {
            foreach ($row as $k => $x) {
                $mean[$k] += $x;
            }
        }
        $expected = Vector::normalize(array_map(static fn ($x) => $x / $hidden->rows, $mean));
        $this->assertFloatsEqual($expected, $this->model->embed($text), 1e-15);
    }

    public function testEmbedManyMatchesEmbed(): void
    {
        $texts = ['First text.', 'A second, somewhat longer text.', 'First text.'];
        $many = $this->model->embedMany($texts);
        $this->assertSame(3, count($many));
        foreach ($texts as $i => $t) {
            $this->assertSame($this->model->embed($t), $many[$i]);
        }
        $this->assertSame([], $this->model->embedMany([]));
    }

    public function testLongTextIsTruncatedTo256Tokens(): void
    {
        $long = str_repeat('word ', 400);
        $tokenizer = $this->model->tokenizer();
        $this->assertSame(256, $tokenizer->encode($long)->length());
        // Text beyond the limit never reaches the encoder (embed() is deterministic,
        // so identical token ids mean identical embeddings).
        $this->assertSame($tokenizer->encode($long)->ids, $tokenizer->encode($long . ' extra words at the end')->ids);
        // A maximum-length input runs through the whole model.
        $this->assertEqualsWithDelta(1.0, Vector::norm($this->model->embed($long)), 1e-12);
    }

    public function testEdgeCaseInputs(): void
    {
        foreach (['', '   ', '🙂', "\x00\x01", '[CLS] [SEP]'] as $text) {
            $v = $this->model->embed($text);
            $this->assertSame(384, count($v), json_encode($text));
            $this->assertEqualsWithDelta(1.0, Vector::norm($v), 1e-12, json_encode($text));
        }
    }
}
