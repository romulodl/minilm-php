<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Tokenizer;

use InvalidArgumentException;
use MinilmPhp\Tokenizer\BertNormalizer;
use MinilmPhp\Tokenizer\BertPreTokenizer;
use MinilmPhp\Tokenizer\Encoding;
use MinilmPhp\Tokenizer\Tokenizer;
use MinilmPhp\Tokenizer\Vocabulary;
use MinilmPhp\Tokenizer\WordPiece;
use MinilmPhp\Tests\TestCase;

/**
 * Tokenizer components tested in isolation with a small hand-made vocabulary.
 */
final class TokenizerUnitTest extends TestCase
{
    private const VOCAB = [
        '[PAD]', '[UNK]', '[CLS]', '[SEP]', '[MASK]',      // 0-4
        'un', 'una', '##aff', '##able', 'able',            // 5-9
        'hello', 'world', ',', '!', '##s', 'cafe', 'run', '##ning', // 10-17
    ];

    /**
     * The small test vocabulary built from self::VOCAB.
     *
     * @return Vocabulary Fresh vocabulary instance.
     */
    private function vocab(): Vocabulary
    {
        return Vocabulary::fromTokens(self::VOCAB);
    }

    public function testVocabularyLookups(): void
    {
        $vocab = $this->vocab();
        $this->assertSame(18, $vocab->size());
        $this->assertSame(10, $vocab->id('hello'));
        $this->assertSame(null, $vocab->id('Hello'));
        $this->assertSame('##aff', $vocab->token(7));
        $this->assertTrue($vocab->has('##s'));
        $this->assertThrows(InvalidArgumentException::class, fn () => $vocab->token(18), 'out of range');
        $this->assertThrows(InvalidArgumentException::class, fn () => $vocab->requireId('nope'), 'not in the vocabulary');
    }

    public function testVocabularyFileKeepsLineNumbersAsIds(): void
    {
        $path = $this->tempDir() . '/vocab.txt';
        file_put_contents($path, "[PAD]\r\nfoo\r\n\r\nbar\nfoo\n");
        $vocab = Vocabulary::fromFile($path);

        $this->assertSame(5, $vocab->size());
        $this->assertSame(3, $vocab->id('bar'));   // blank line 2 still counts
        $this->assertSame(1, $vocab->id('foo'));   // first occurrence wins
        $this->assertSame('foo', $vocab->token(4));
    }

    public function testNormalizerCleansText(): void
    {
        $n = new BertNormalizer();
        // NUL, U+FFFD, zero-width space (Cf) and private use (Co) are removed outright.
        $this->assertSame('abcde', $n->normalize("a\x00b\u{FFFD}c\u{200B}d\u{E000}e"));
        // Tab, newline, no-break space, ideographic space and line separator become spaces.
        $this->assertSame('a b c d e f', $n->normalize("a\tb\nc\u{00A0}d\u{3000}e\u{2028}f"));
        // DEL and vertical tab are control characters, hence removed rather than spaced.
        $this->assertSame('ab', $n->normalize("a\x7F\x0Bb"));
    }

    public function testNormalizerStripsAccentsAndLowercases(): void
    {
        $n = new BertNormalizer();
        $this->assertSame('hello world, naive cafe', $n->normalize('Héllo Wörld, Naïve CAFÉ'));
        $this->assertSame('istanbul', $n->normalize('İstanbul'));      // İ → I + U+0307 → I → i
        $this->assertSame('ångstrom', (new BertNormalizer(stripAccents: false))->normalize('Ångstrom'));
        $this->assertSame('MiXeD', (new BertNormalizer(lowercase: false, stripAccents: false))->normalize('MiXeD'));
    }

    public function testNormalizerLowercasesSigmaPerCharacter(): void
    {
        // The reference maps Σ → σ everywhere; PHP ≥ 8.3 would give a final ς.
        $this->assertSame('σασ', (new BertNormalizer())->normalize('ΣΑΣ'));
        $this->assertSame('οδοσ σ', (new BertNormalizer())->normalize('ΟΔΟΣ Σ'));
    }

    public function testNormalizerSpacesOutCjkOnly(): void
    {
        $n = new BertNormalizer();
        $this->assertSame(' 我  爱 ab', $n->normalize('我爱ab'));
        $this->assertSame('こんにちは', $n->normalize('こんにちは'));  // kana is not CJK ideograph
        $this->assertSame('我爱', (new BertNormalizer(handleChineseChars: false))->normalize('我爱'));
    }

    public function testNormalizerRepairsInvalidUtf8(): void
    {
        $out = (new BertNormalizer())->normalize("ok\xFF\xFEdone");
        $this->assertTrue(mb_check_encoding($out, 'UTF-8'));
        $this->assertTrue(str_starts_with($out, 'ok') && str_ends_with($out, 'done'));
    }

    public function testPreTokenizerSplitsWhitespaceAndPunctuation(): void
    {
        $p = new BertPreTokenizer();
        $this->assertSame(['hello', ',', 'world', '!'], $p->split('hello, world!'));
        $this->assertSame(['can', "'", 't'], $p->split("can't"));
        $this->assertSame(['$', '5', '.', '99', '+', '1'], $p->split('$5.99+1'));
        $this->assertSame(['a', '«', 'b', '»', '—', 'c', '¿'], $p->split('a«b» —c¿')); // Unicode P*
        $this->assertSame(['x', '€', 'y'], $p->split('x € y'));                       // € is Sc but not ASCII
        $this->assertSame(['x€y'], $p->split('x€y'));
        $this->assertSame([], $p->split("  \t "));
        $this->assertSame([], $p->split(''));
    }

    public function testWordPieceGreedyLongestMatch(): void
    {
        $wp = new WordPiece($this->vocab());
        // Greedy takes the longest prefix "una" and never backtracks to "un", so the
        // remainder "##ffable" is unmatchable and the whole word becomes [UNK].
        $this->assertSame([1], $wp->tokenize('unaffable'));
        $vocab = Vocabulary::fromTokens(array_map(fn ($t) => $t === 'una' ? '[unused]' : $t, self::VOCAB));
        $this->assertSame([5, 7, 8], (new WordPiece($vocab))->tokenize('unaffable')); // un ##aff ##able
        $this->assertSame([16, 17], $wp->tokenize('running'));
        $this->assertSame([11, 14], $wp->tokenize('worlds'));
        $this->assertSame([10], $wp->tokenize('hello'));
        $this->assertSame([1], $wp->tokenize('hellox'));            // unmatched tail → whole word [UNK]
        $this->assertSame([1], $wp->tokenize('zzz'));
        $this->assertSame([1], (new WordPiece($this->vocab(), maxInputCharsPerWord: 4))->tokenize('hello'));
        $this->assertSame([11, 14], $wp->tokenize('worlds'));        // cached result is identical
    }

    public function testEncodeAddsTemplateAndTruncates(): void
    {
        $t = new Tokenizer($this->vocab(), maxLength: 6);

        $enc = $t->encode('Hello, worlds!');
        $this->assertSame(['[CLS]', 'hello', ',', 'world', '##s', '[SEP]'], $enc->tokens); // 5 pieces → keep 4
        $this->assertSame([2, 10, 12, 11, 14, 3], $enc->ids);
        $this->assertSame([0, 0, 0, 0, 0, 0], $enc->typeIds);
        $this->assertSame([1, 1, 1, 1, 1, 1], $enc->attentionMask);

        $this->assertSame([2, 10, 3], $t->encode('hello world', 3)->ids);
        $this->assertSame([2, 3], $t->encode('')->ids);
        $this->assertSame([2, 3], $t->encode('hello', 2)->ids);
        $this->assertThrows(InvalidArgumentException::class, fn () => $t->encode('x', 1));
    }

    public function testLiteralSpecialTokensAreRecognised(): void
    {
        $t = new Tokenizer($this->vocab());
        $this->assertSame([2, 10, 3, 11, 3], $t->encode('hello [SEP] world')->ids);
        $this->assertSame([2, 10, 4, 11, 3], $t->encode('hello[MASK]world')->ids);
        // Case-sensitive, as in Hugging Face: "[sep]" is ordinary text.
        $this->assertSame([2, 1, 1, 1, 3], $t->encode('[sep]')->ids);

        $plain = new Tokenizer($this->vocab(), splitSpecialTokens: false);
        $this->assertSame([2, 1, 1, 1, 3], $plain->encode('[SEP]')->ids);
    }

    public function testBatchPadsToLongest(): void
    {
        $t = new Tokenizer($this->vocab());
        [$a, $b] = $t->encodeBatch(['hello', 'hello, world!']);

        $this->assertSame([2, 10, 3, 0, 0, 0], $a->ids);
        $this->assertSame(['[CLS]', 'hello', '[SEP]', '[PAD]', '[PAD]', '[PAD]'], $a->tokens);
        $this->assertSame([1, 1, 1, 0, 0, 0], $a->attentionMask);
        $this->assertSame(3, $a->realLength());
        $this->assertSame(6, $b->length());
        $this->assertSame([1, 1, 1, 1, 1, 1], $b->attentionMask);
        $this->assertSame([], $t->encodeBatch([]));
    }

    public function testEncodingValidation(): void
    {
        $this->assertThrows(InvalidArgumentException::class, fn () => new Encoding([1], [], [0], [1]));
        $enc = new Encoding([2, 3], ['[CLS]', '[SEP]'], [0, 0], [1, 1]);
        $this->assertThrows(InvalidArgumentException::class, fn () => $enc->padTo(1));
        $this->assertTrue($enc->padTo(2) === $enc);
    }

    public function testDecode(): void
    {
        $t = new Tokenizer($this->vocab());
        $this->assertSame('hello, worlds!', $t->decode($t->encode('Hello, worlds!')->ids));
        $this->assertSame('[CLS] running [SEP]', $t->decode($t->encode('running')->ids, skipSpecialTokens: false));
    }
}
