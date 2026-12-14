<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Tokenizer;

use MinilmPhp\Tokenizer\Tokenizer;
use MinilmPhp\Tests\TestCase;

/**
 * The tokenizer with the real all-MiniLM-L6-v2 vocabulary.
 *
 * Expected values are known outputs of the bert-base-uncased vocabulary that
 * MiniLM shares (e.g. "Hello, world!" → 101 7592 1010 2088 999 102).
 * Hugging Face's own output is compared case by case in ReferenceFixtureTest.
 */
final class RealTokenizerTest extends TestCase
{
    private const MODEL_DIR = __DIR__ . '/../../models/all-minilm-l6-v2';

    private Tokenizer $tokenizer;

    public function setUp(): void
    {
        if (!is_file(self::MODEL_DIR . '/vocab.txt')) {
            $this->skip('model not converted (composer download-model && composer convert-weights)');
        }
        $this->tokenizer = Tokenizer::fromDirectory(self::MODEL_DIR);
    }

    public function testConfiguration(): void
    {
        $this->assertSame(30522, $this->tokenizer->vocabulary()->size());
        $this->assertSame(256, $this->tokenizer->maxLength());
        $vocab = $this->tokenizer->vocabulary();
        $this->assertSame([0, 100, 101, 102, 103], array_map(
            $vocab->requireId(...),
            ['[PAD]', '[UNK]', '[CLS]', '[SEP]', '[MASK]'],
        ));
    }

    public function testKnownEncodings(): void
    {
        $cases = [
            'Hello, world!' => [101, 7592, 1010, 2088, 999, 102],
            'unaffable' => [101, 14477, 20961, 3468, 102],                                  // una ##ffa ##ble
            'The quick brown fox jumps over the lazy dog.' => [101, 1996, 4248, 2829, 4419, 14523, 2058, 1996, 13971, 3899, 1012, 102],
            'Héllo Wörld, naïve café' => [101, 7592, 2088, 1010, 15743, 7668, 102],
            "I can't believe it's \$5.99!" => [101, 1045, 2064, 1005, 1056, 2903, 2009, 1005, 1055, 1002, 1019, 1012, 5585, 999, 102],
            'Transformers tokenization is subword-based' => [101, 19081, 19204, 3989, 2003, 4942, 18351, 1011, 2241, 102],
            '我爱北京' => [101, 1855, 100, 1781, 1755, 102],                                 // 爱 is not in the vocabulary
            '🙂 emoji' => [101, 100, 7861, 29147, 2072, 102],
        ];
        foreach ($cases as $text => $ids) {
            $this->assertSame($ids, $this->tokenizer->encode($text)->ids, $text);
        }
    }

    public function testTruncatesTo256(): void
    {
        $enc = $this->tokenizer->encode(str_repeat('hello world ', 300));
        $this->assertSame(256, $enc->length());
        $this->assertSame(101, $enc->ids[0]);
        $this->assertSame(102, $enc->ids[255]);
        $this->assertSame(2088, $enc->ids[254]); // 254 pieces kept, alternating hello/world: the 254th is "world"
    }

    public function testDecodeRoundTrip(): void
    {
        $text = 'the quick brown fox jumps over the lazy dog.';
        $this->assertSame($text, $this->tokenizer->decode($this->tokenizer->encode($text)->ids));
    }

    public function testThroughput(): void
    {
        $text = 'Sentence embeddings map text to dense vectors, so that similar meanings land close together. ';
        $doc = str_repeat($text, 50);
        $start = microtime(true);
        $tokens = 0;
        for ($i = 0; $i < 20; $i++) {
            $tokens += count($this->tokenizer->tokenize($doc . $i));
        }
        $seconds = microtime(true) - $start;
        fprintf(STDOUT, "\n  [tokenizer: %s tokens/s]\n", number_format($tokens / $seconds));
        $this->assertTrue($tokens > 0);
    }
}
