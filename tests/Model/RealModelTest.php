<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Model;

use MinilmPhp\Model\ModelLoader;
use MinilmPhp\Model\Safetensors\SafetensorsReader;
use MinilmPhp\Tests\TestCase;

/**
 * Checks the converted all-MiniLM-L6-v2 weights against the original safetensors file.
 * Skipped unless tools/download-model.php and tools/convert-weights.php have been run.
 */
final class RealModelTest extends TestCase
{
    private const SOURCE = __DIR__ . '/../../models/source/all-MiniLM-L6-v2';
    private const CONVERTED = __DIR__ . '/../../models/all-minilm-l6-v2';

    public function setUp(): void
    {
        if (!is_file(self::CONVERTED . '/weights.php') || !is_file(self::SOURCE . '/model.safetensors')) {
            $this->skip('model not downloaded/converted (composer download-model && composer convert-weights)');
        }
    }

    public function testArchitectureMatchesMiniLM(): void
    {
        $loader = ModelLoader::load(self::CONVERTED);
        $config = $loader->config();

        $this->assertSame(30522, $config->vocabSize);
        $this->assertSame(384, $config->hiddenSize);
        $this->assertSame(6, $config->numLayers);
        $this->assertSame(12, $config->numHeads);
        $this->assertSame(32, $config->headSize());
        $this->assertSame(1536, $config->intermediateSize);
        $this->assertSame(256, $config->maxSeqLength);
        $this->assertSame('gelu', $config->hiddenAct);

        $this->assertSame(5 + 16 * 6, count($loader->names()));
        $params = 0;
        foreach ($loader->names() as $name) {
            $params += array_product($loader->shape($name));
        }
        // 22,713,216 total in the checkpoint minus the unused 384x384 pooler (147,840).
        $this->assertSame(22_565_376, $params);
    }

    public function testConvertedValuesAreBitExact(): void
    {
        $loader = ModelLoader::load(self::CONVERTED);
        $reader = SafetensorsReader::open(self::SOURCE . '/model.safetensors');
        $prefix = $reader->has('embeddings.LayerNorm.weight') ? '' : 'bert.';

        foreach ($loader->names() as $name) {
            if ($name === 'embeddings.word_embeddings.weight') {
                continue; // checked row-wise below to keep memory down
            }
            $this->assertSame($reader->readFloats($prefix . $name), $loader->floats($name), $name);
        }

        $source = $reader->readRaw($prefix . 'embeddings.word_embeddings.weight');
        foreach ([0, 101, 102, 2023, 30521] as $id) {
            $expected = array_values(unpack('g*', substr($source, $id * 384 * 4, 384 * 4)));
            $this->assertSame($expected, $loader->row('embeddings.word_embeddings.weight', $id), "row {$id}");
        }
    }

    public function testEncoderWeightsFitInModestMemory(): void
    {
        $loader = ModelLoader::load(self::CONVERTED);
        $before = memory_get_usage();
        $start = microtime(true);

        $weights = [];
        foreach ($loader->names() as $name) {
            if ($name !== 'embeddings.word_embeddings.weight') {
                $weights[$name] = $loader->floats($name);
            }
        }
        $mb = (memory_get_usage() - $before) / 1048576;
        fprintf(STDOUT, "\n  [encoder weights: %.0f MB in PHP arrays, loaded in %.2fs]\n", $mb, microtime(true) - $start);

        // ~10.8M floats. Ideal is 16 bytes/float (~173 MB), but PHP rounds packed-array
        // capacity up to a power of two, and every matrix here is an unlucky size
        // (e.g. 1536x384 = 589,824 -> 1,048,576 slots), giving ~293 MB in practice.
        // The 30,522x384 word-embedding table is never decoded in full, which saves
        // a further ~330 MB. Tighter layouts are a milestone-3 (Tensor) decision.
        $this->assertTrue($mb < 320, sprintf('encoder weights used %.0f MB', $mb));
    }
}
