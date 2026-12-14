<?php

declare(strict_types=1);

namespace MinilmPhp\Tokenizer;

/**
 * Splits normalised text into words: the "BertPreTokenizer" step.
 *
 * - Whitespace separates words and is dropped.
 * - Every punctuation character becomes a word of its own.
 *
 *   "hello, world!"  → ["hello", ",", "world", "!"]
 *   "can't"          → ["can", "'", "t"]
 *   "$5.99"          → ["$", "5", ".", "99"]
 *
 * "Punctuation" means any ASCII punctuation (which includes symbols such as
 * $ + < = > ^ ` | ~) or any character in Unicode category P*.
 */
final class BertPreTokenizer
{
    /** ASCII punctuation ranges plus Unicode punctuation (P*). */
    private const PUNCT = '!-\/:-@\[-`{-~\p{P}';

    /**
     * Unicode White_Space characters. After BertNormalizer has run, only " "
     * normally remains, but the full set keeps this class usable on its own.
     */
    private const SPACE = '\t\n\x{0B}\x{0C}\r\x{20}\x{85}\x{A0}\x{1680}\x{2000}-\x{200A}'
        . '\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}';

    /** One punctuation character, or a run of characters that are neither punctuation nor whitespace. */
    private const WORD = '/[' . self::PUNCT . ']|[^' . self::PUNCT . self::SPACE . ']+/u';

    /**
     * @param string $text Normalised UTF-8 text.
     *
     * @return list<string> Words, in order.
     */
    public function split(string $text): array
    {
        if ($text === '') {
            return [];
        }
        preg_match_all(self::WORD, $text, $matches);

        return $matches[0];
    }
}
