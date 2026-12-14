<?php

declare(strict_types=1);

namespace MinilmPhp\Tokenizer;

use InvalidArgumentException;

/**
 * WordPiece vocabulary: a bidirectional map between token strings and ids.
 *
 * vocab.txt holds one token per line; the zero-based line number is the id.
 * For all-MiniLM-L6-v2 this gives 30,522 tokens, with the special tokens at
 * [PAD] = 0, [UNK] = 100, [CLS] = 101, [SEP] = 102, [MASK] = 103.
 * Word-continuation pieces carry a "##" prefix (e.g. "##able").
 */
final class Vocabulary
{
    /**
     * @param array<string, int> $tokenToId Token => id.
     * @param list<string>       $idToToken Id => token.
     */
    private function __construct(
        private readonly array $tokenToId,
        private readonly array $idToToken,
    ) {
    }

    /**
     * Load a vocab.txt file (UTF-8, one token per line, "\n" or "\r\n" line endings).
     *
     * @param string $path Path to vocab.txt.
     *
     * @return self The loaded vocabulary.
     *
     * @throws InvalidArgumentException If the file is missing or empty.
     */
    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw new InvalidArgumentException("Vocabulary file not found: {$path}");
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false || $lines === []) {
            throw new InvalidArgumentException("Vocabulary file is empty: {$path}");
        }

        // Strip a trailing "\r" from Windows line endings, but keep every line,
        // including blank ones: removing a line would shift every later id.
        $lines = array_map(static fn (string $l): string => rtrim($l, "\r"), $lines);

        return self::fromTokens($lines);
    }

    /**
     * Build from an ordered token list (index = id).
     *
     * If a token appears twice, the first id wins, as in Hugging Face's loader.
     *
     * @param list<string> $tokens Tokens in id order: $tokens[$id] is the token for $id.
     *
     * @return self The vocabulary.
     */
    public static function fromTokens(array $tokens): self
    {
        $map = [];
        foreach ($tokens as $id => $token) {
            $map[$token] ??= $id;
        }

        return new self($map, array_values($tokens));
    }

    /**
     * Number of tokens (the model's vocab_size).
     *
     * @return int Number of tokens.
     */
    public function size(): int
    {
        return count($this->idToToken);
    }

    /**
     * Whether the exact token string exists (case-sensitive, "##" prefix included).
     *
     * @param string $token Token string, e.g. "hello" or "##ing".
     *
     * @return bool True if the token is in the vocabulary.
     */
    public function has(string $token): bool
    {
        return isset($this->tokenToId[$token]);
    }

    /**
     * Id of a token, or null if it is not in the vocabulary.
     *
     * @param string $token Token string, e.g. "hello" or "##ing".
     *
     * @return int|null The token's id, or null if unknown.
     */
    public function id(string $token): ?int
    {
        return $this->tokenToId[$token] ?? null;
    }

    /**
     * Token string for an id.
     *
     * @param int $id Token id, 0 to size() − 1.
     *
     * @return string The token string.
     *
     * @throws InvalidArgumentException If the id is out of range.
     */
    public function token(int $id): string
    {
        return $this->idToToken[$id]
            ?? throw new InvalidArgumentException("Token id {$id} out of range (vocabulary has {$this->size()})");
    }

    /**
     * Id of a token that must exist, such as a special token.
     *
     * @param string $token Token string, e.g. "[CLS]".
     *
     * @return int The token's id.
     *
     * @throws InvalidArgumentException If the token is missing.
     */
    public function requireId(string $token): int
    {
        return $this->tokenToId[$token]
            ?? throw new InvalidArgumentException("Token '{$token}' is not in the vocabulary");
    }
}
