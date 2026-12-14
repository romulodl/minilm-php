<?php

declare(strict_types=1);

namespace MinilmPhp\Tokenizer;

use Normalizer;
use RuntimeException;

/**
 * Text normalisation step of the BERT tokenizer.
 *
 * Mirrors the "BertNormalizer" of Hugging Face tokenizers (the Rust "fast"
 * tokenizer that sentence-transformers uses), applying in this order:
 *
 *   1. clean_text:   drop NUL, U+FFFD and control/format/unassigned/private-use
 *                    characters (Unicode category C*), except \t \n \r; map every
 *                    whitespace character to a plain space.
 *   2. chinese:      put spaces around CJK ideographs so each becomes its own word.
 *   3. strip_accents: Unicode NFD decomposition, then drop non-spacing marks (Mn),
 *                    e.g. "é" → "e" + U+0301 → "e".
 *   4. lowercase:    per-character Unicode lowercasing.
 *
 * all-MiniLM-L6-v2 enables all four (strip_accents is unset in
 * tokenizer.json and then follows lowercase).
 *
 * Accent stripping needs ext-intl for Normalizer::normalize().
 */
final class BertNormalizer
{
    /**
     * Characters removed by clean_text: NUL, U+FFFD, and categories Cc (control),
     * Cf (format, e.g. zero-width space), Cn (unassigned), Co (private use);
     * \t \n \r are excluded because they count as whitespace. Cs (surrogates)
     * cannot appear in valid UTF-8.
     */
    private const CONTROL = '/(?![\t\n\r])[\x{0}\x{FFFD}\p{Cc}\p{Cf}\p{Cn}\p{Co}]/u';

    /**
     * Whitespace mapped to " " by clean_text: \t \n \r, space separators (Zs,
     * which includes U+00A0 no-break space and U+3000 ideographic space), and
     * the line/paragraph separators U+2028/U+2029. Other Unicode whitespace
     * (\v, \f, U+0085) is category Cc and has already been removed.
     */
    private const WHITESPACE = '/[\t\n\r\p{Zs}\x{2028}\x{2029}]/u';

    /**
     * CJK ideograph blocks, as defined by BERT's _is_chinese_char. Japanese
     * kana and Korean hangul are not included: they are split by WordPiece
     * like any other script.
     */
    private const CJK = '/([\x{4E00}-\x{9FFF}\x{3400}-\x{4DBF}\x{20000}-\x{2A6DF}\x{2A700}-\x{2B73F}'
        . '\x{2B740}-\x{2B81F}\x{2B820}-\x{2CEAF}\x{F900}-\x{FAFF}\x{2F800}-\x{2FA1F}])/u';

    /** Non-spacing combining marks, removed after NFD decomposition. */
    private const NONSPACING_MARK = '/\p{Mn}/u';

    /** U+03A3 GREEK CAPITAL LETTER SIGMA, the one letter whose lowercase depends on context. */
    private const CAPITAL_SIGMA = "\u{03A3}";

    /**
     * @param bool $cleanText          Step 1 (clean_text).
     * @param bool $handleChineseChars Step 2 (handle_chinese_chars).
     * @param bool $stripAccents       Step 3 (strip_accents).
     * @param bool $lowercase          Step 4 (lowercase).
     *
     * @throws RuntimeException If accent stripping is requested but ext-intl is missing.
     */
    public function __construct(
        public readonly bool $cleanText = true,
        public readonly bool $handleChineseChars = true,
        public readonly bool $stripAccents = true,
        public readonly bool $lowercase = true,
    ) {
        if ($stripAccents && !class_exists(Normalizer::class)) {
            throw new RuntimeException('Accent stripping needs the intl extension (ext-intl) for Unicode NFD');
        }
    }

    /**
     * Normalise a UTF-8 string.
     *
     * Invalid UTF-8 byte sequences are replaced with "?" first, because the
     * Unicode-aware regular expressions refuse invalid input.
     *
     * @param string $text Raw input text (UTF-8).
     *
     * @return string Normalised text.
     */
    public function normalize(string $text): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_scrub($text, 'UTF-8');
        }

        // Fast path: printable ASCII with ordinary whitespace needs only lowercasing.
        if (!preg_match('/[^\x20-\x7E\t\n\r]/', $text)) {
            $text = $this->cleanText ? strtr($text, "\t\n\r", '   ') : $text;

            return $this->lowercase ? strtolower($text) : $text;
        }

        if ($this->cleanText) {
            $text = preg_replace(self::CONTROL, '', $text);
            $text = preg_replace(self::WHITESPACE, ' ', $text);
        }
        if ($this->handleChineseChars) {
            $text = preg_replace(self::CJK, ' $1 ', $text);
        }
        if ($this->stripAccents) {
            $text = preg_replace(self::NONSPACING_MARK, '', (string) Normalizer::normalize($text, Normalizer::FORM_D));
        }
        if ($this->lowercase) {
            $text = $this->lowercase($text);
        }

        return $text;
    }

    /**
     * Lowercase each character independently, as the reference tokenizer does.
     *
     * Since PHP 8.3, mb_strtolower() applies the context-dependent "final sigma"
     * rule (Σ at the end of a word → ς). The reference lowercases character by
     * character (Σ → σ always), so strings containing Σ are lowercased one
     * character at a time to keep token ids identical.
     *
     * @param string $text Valid UTF-8 text.
     *
     * @return string Lowercased text.
     */
    private function lowercase(string $text): string
    {
        if (!str_contains($text, self::CAPITAL_SIGMA)) {
            return mb_strtolower($text, 'UTF-8');
        }

        return implode('', array_map(
            static fn (string $c): string => mb_strtolower($c, 'UTF-8'),
            mb_str_split($text, 1, 'UTF-8'),
        ));
    }
}
