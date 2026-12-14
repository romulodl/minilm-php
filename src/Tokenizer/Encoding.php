<?php

declare(strict_types=1);

namespace MinilmPhp\Tokenizer;

use InvalidArgumentException;

/**
 * Result of tokenizing one text: everything the model's forward pass needs.
 *
 * All four lists have the same length, one entry per token position:
 *
 *   tokens         ["[CLS]", "hello", ",", "world", "!", "[SEP]", "[PAD]"]
 *   ids            [101,     7592,    1010, 2088,   999, 102,     0]
 *   typeIds        [0,       0,       0,    0,      0,   0,       0]   segment ids (always 0 for one text)
 *   attentionMask  [1,       1,       1,    1,      1,   1,       0]   0 = padding, ignored by attention and pooling
 */
final readonly class Encoding
{
    /**
     * @param list<int>    $ids           Vocabulary ids.
     * @param list<string> $tokens        Token strings (for inspection and debugging).
     * @param list<int>    $typeIds       Segment ids (token_type_ids).
     * @param list<int>    $attentionMask 1 for real tokens, 0 for padding.
     *
     * @throws InvalidArgumentException If the lists differ in length.
     */
    public function __construct(
        public array $ids,
        public array $tokens,
        public array $typeIds,
        public array $attentionMask,
    ) {
        $n = count($ids);
        if (count($tokens) !== $n || count($typeIds) !== $n || count($attentionMask) !== $n) {
            throw new InvalidArgumentException('Encoding lists must all have the same length');
        }
    }

    /**
     * Total number of positions, padding included.
     *
     * @return int Number of positions.
     */
    public function length(): int
    {
        return count($this->ids);
    }

    /**
     * Number of real (non-padding) tokens, [CLS] and [SEP] included.
     *
     * @return int Number of positions whose attention mask is 1.
     */
    public function realLength(): int
    {
        return array_sum($this->attentionMask);
    }

    /**
     * Copy padded on the right to $length positions.
     *
     * @param int    $length   Target length; must be ≥ the current length.
     * @param int    $padId    Id of the padding token ([PAD] = 0).
     * @param string $padToken Padding token string.
     *
     * @return self A new padded encoding, or this one if no padding is needed.
     *
     * @throws InvalidArgumentException If $length is shorter than the encoding.
     */
    public function padTo(int $length, int $padId = 0, string $padToken = '[PAD]'): self
    {
        $extra = $length - $this->length();
        if ($extra < 0) {
            throw new InvalidArgumentException("Cannot pad an encoding of length {$this->length()} to {$length}");
        }
        if ($extra === 0) {
            return $this;
        }

        return new self(
            array_merge($this->ids, array_fill(0, $extra, $padId)),
            array_merge($this->tokens, array_fill(0, $extra, $padToken)),
            array_merge($this->typeIds, array_fill(0, $extra, 0)),
            array_merge($this->attentionMask, array_fill(0, $extra, 0)),
        );
    }
}
