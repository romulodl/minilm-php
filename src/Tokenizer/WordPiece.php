<?php

declare(strict_types=1);

namespace MinilmPhp\Tokenizer;

/**
 * The WordPiece model: splits one word into vocabulary pieces.
 *
 * Greedy longest-match-first, left to right:
 *
 *   "unaffable" → try "unaffable", "unaffabl", ... → "un" matches
 *               → try "##affable", "##affabl", ... → "##aff" matches
 *               → try "##able"                     → matches
 *               = ["un", "##aff", "##able"]
 *
 * Pieces after the first carry the "##" continuation prefix. If any part of
 * the word cannot be matched, the whole word becomes [UNK] (no partial
 * output), and so does any word longer than $maxInputCharsPerWord characters.
 *
 * Results are cached per word, because natural text repeats words heavily.
 */
final class WordPiece
{
    /** Cache size limit; the cache is cleared when it is reached. */
    private const CACHE_LIMIT = 20000;

    /** @var array<string, list<int>> Word => piece ids. */
    private array $cache = [];

    /** Id of the unknown token, looked up once. */
    private readonly int $unkId;

    /**
     * @param Vocabulary $vocab                   Token vocabulary.
     * @param string     $unkToken                Token used for words that cannot be split.
     * @param string     $continuingPrefix        Prefix marking a piece that continues a word.
     * @param int        $maxInputCharsPerWord    Longer words become $unkToken without being split.
     */
    public function __construct(
        private readonly Vocabulary $vocab,
        private readonly string $unkToken = '[UNK]',
        private readonly string $continuingPrefix = '##',
        private readonly int $maxInputCharsPerWord = 100,
    ) {
        $this->unkId = $vocab->requireId($unkToken);
    }

    /**
     * Split one word into piece ids.
     *
     * @param string $word A single word from BertPreTokenizer (no whitespace).
     *
     * @return list<int> Piece ids; [UNK] alone if the word cannot be split.
     */
    public function tokenize(string $word): array
    {
        if (isset($this->cache[$word])) {
            return $this->cache[$word];
        }
        if (count($this->cache) >= self::CACHE_LIMIT) {
            $this->cache = [];
        }

        return $this->cache[$word] = $this->split($word);
    }

    /**
     * Greedy longest-match split, without caching.
     *
     * Works on byte offsets of character boundaries, so every candidate
     * substring is a cheap substr() and never cuts a UTF-8 character in half.
     *
     * @param string $word A single word (no whitespace).
     *
     * @return list<int> Piece ids; [UNK] alone if the word cannot be split.
     */
    private function split(string $word): array
    {
        // Over-long words are unknown, even if they happen to be in the vocabulary.
        // strlen() is an upper bound on the character count, so it skips mb_strlen() for short words.
        if (strlen($word) > $this->maxInputCharsPerWord && mb_strlen($word, 'UTF-8') > $this->maxInputCharsPerWord) {
            return [$this->unkId];
        }

        // Whole word in the vocabulary: by far the most common case.
        $id = $this->vocab->id($word);
        if ($id !== null) {
            return [$id];
        }

        // Byte offset of each character start, plus the end of the string.
        $chars = mb_str_split($word, 1, 'UTF-8');
        $numChars = count($chars);
        $bounds = [0];
        foreach ($chars as $char) {
            $bounds[] = end($bounds) + strlen($char);
        }

        $ids = [];
        $start = 0;
        while ($start < $numChars) {
            // Shrink the candidate from the right until it is in the vocabulary.
            $found = null;
            for ($end = $numChars; $end > $start; $end--) {
                $piece = substr($word, $bounds[$start], $bounds[$end] - $bounds[$start]);
                if ($start > 0) {
                    $piece = $this->continuingPrefix . $piece;
                }
                $found = $this->vocab->id($piece);
                if ($found !== null) {
                    break;
                }
            }

            if ($found === null) {
                return [$this->unkId]; // some part is unmatchable: the whole word is unknown
            }
            $ids[] = $found;
            $start = $end;
        }

        return $ids;
    }
}
