<?php

declare(strict_types=1);

namespace MinilmPhp\Tokenizer;

use InvalidArgumentException;

/**
 * Full BERT tokenizer for all-MiniLM-L6-v2: text in, model input ids out.
 *
 * Pipeline (matching the model's tokenizer.json):
 *
 *   text
 *    │  1. split out special tokens written literally in the text ("[SEP]" → 102)
 *    │  2. BertNormalizer    clean, space out CJK, strip accents, lowercase
 *    │  3. BertPreTokenizer  split on whitespace and punctuation
 *    │  4. WordPiece         greedy longest-match pieces, [UNK] when impossible
 *    │  5. truncate          to maxLength − 2 pieces
 *    │  6. template          [CLS] pieces [SEP]
 *    ▼
 *   Encoding (ids, tokens, typeIds, attentionMask)
 *
 * Example:
 *
 *   $tokenizer = Tokenizer::fromDirectory('models/all-minilm-l6-v2');
 *   $enc = $tokenizer->encode('Hello, world!');
 *   // $enc->tokens = ["[CLS]", "hello", ",", "world", "!", "[SEP]"]
 *   // $enc->ids    = [101, 7592, 1010, 2088, 999, 102]
 */
final class Tokenizer
{
    /** Special tokens, in the order of tokenizer.json's added_tokens. */
    private const SPECIAL_TOKENS = ['[PAD]', '[UNK]', '[CLS]', '[SEP]', '[MASK]'];

    private readonly int $clsId;
    private readonly int $sepId;
    private readonly int $padId;

    /** @var array<string, int> Special token string => id. */
    private readonly array $specialIds;

    /** Regex matching any special token literally, or null when splitting them is disabled. */
    private readonly ?string $specialPattern;

    /**
     * @param Vocabulary       $vocab               Token vocabulary.
     * @param BertNormalizer   $normalizer          Text normalisation.
     * @param BertPreTokenizer $preTokenizer        Word splitting.
     * @param WordPiece        $wordPiece           Sub-word splitting.
     * @param int              $maxLength           Default maximum length, [CLS] and [SEP] included (256 for MiniLM).
     * @param bool             $splitSpecialTokens  Treat "[CLS]", "[SEP]", ... written in the input as the special
     *                                              tokens, as Hugging Face does. Disable to tokenize them as plain text.
     *
     * @throws InvalidArgumentException If $maxLength < 2 or a special token is missing from the vocabulary.
     */
    public function __construct(
        private readonly Vocabulary $vocab,
        private readonly BertNormalizer $normalizer = new BertNormalizer(),
        private readonly BertPreTokenizer $preTokenizer = new BertPreTokenizer(),
        private ?WordPiece $wordPiece = null,
        private readonly int $maxLength = 256,
        bool $splitSpecialTokens = true,
    ) {
        if ($maxLength < 2) {
            throw new InvalidArgumentException('maxLength must leave room for [CLS] and [SEP]');
        }
        $this->wordPiece ??= new WordPiece($vocab);
        $this->clsId = $vocab->requireId('[CLS]');
        $this->sepId = $vocab->requireId('[SEP]');
        $this->padId = $vocab->requireId('[PAD]');

        $ids = [];
        foreach (self::SPECIAL_TOKENS as $token) {
            $ids[$token] = $vocab->requireId($token);
        }
        $this->specialIds = $ids;
        $this->specialPattern = $splitSpecialTokens
            ? '/(' . implode('|', array_map(static fn ($t) => preg_quote($t, '/'), self::SPECIAL_TOKENS)) . ')/'
            : null;
    }

    /**
     * Build the tokenizer from a model directory.
     *
     * Reads vocab.txt (required), tokenizer_config.json for the normaliser flags
     * and sentence_bert_config.json for max_seq_length (both optional, with
     * all-MiniLM-L6-v2 defaults).
     *
     * @param string $dir Model directory, e.g. "models/all-minilm-l6-v2".
     *
     * @return self Tokenizer configured for the model.
     *
     * @throws InvalidArgumentException If vocab.txt is missing.
     */
    public static function fromDirectory(string $dir): self
    {
        $dir = rtrim($dir, '/');
        $config = self::readJson("{$dir}/tokenizer_config.json");
        $sentence = self::readJson("{$dir}/sentence_bert_config.json");

        $lowercase = (bool) ($config['do_lower_case'] ?? true);
        $normalizer = new BertNormalizer(
            cleanText: true,
            handleChineseChars: (bool) ($config['tokenize_chinese_chars'] ?? true),
            // null (unset) means "same as lowercase", as in Hugging Face.
            stripAccents: (bool) ($config['strip_accents'] ?? $lowercase),
            lowercase: $lowercase,
        );

        return new self(
            vocab: Vocabulary::fromFile("{$dir}/vocab.txt"),
            normalizer: $normalizer,
            maxLength: (int) ($sentence['max_seq_length'] ?? 256),
        );
    }

    /**
     * The vocabulary in use.
     *
     * @return Vocabulary The token vocabulary.
     */
    public function vocabulary(): Vocabulary
    {
        return $this->vocab;
    }

    /**
     * Default maximum sequence length, [CLS] and [SEP] included.
     *
     * @return int Maximum number of tokens per text.
     */
    public function maxLength(): int
    {
        return $this->maxLength;
    }

    /**
     * Word-piece ids for a text, without [CLS]/[SEP] and without truncation.
     *
     * @param string $text UTF-8 input.
     *
     * @return list<int> Piece ids in text order.
     */
    public function tokenize(string $text): array
    {
        $ids = [];
        foreach ($this->segments($text) as $segment) {
            if (is_int($segment)) {
                $ids[] = $segment; // special token written in the text
                continue;
            }
            foreach ($this->preTokenizer->split($this->normalizer->normalize($segment)) as $word) {
                foreach ($this->wordPiece->tokenize($word) as $id) {
                    $ids[] = $id;
                }
            }
        }

        return $ids;
    }

    /**
     * Encode one text for the model: tokenize, truncate, add [CLS] … [SEP].
     *
     * @param string   $text      UTF-8 input.
     * @param int|null $maxLength Maximum length including [CLS] and [SEP]; null uses the default (256).
     *
     * @return Encoding Ids, tokens, type ids and attention mask, at most $maxLength long.
     *
     * @throws InvalidArgumentException If $maxLength < 2.
     */
    public function encode(string $text, ?int $maxLength = null): Encoding
    {
        $maxLength ??= $this->maxLength;
        if ($maxLength < 2) {
            throw new InvalidArgumentException('maxLength must leave room for [CLS] and [SEP]');
        }

        // Truncate the pieces, not the template: [SEP] is always kept.
        $pieces = array_slice($this->tokenize($text), 0, $maxLength - 2);
        $ids = [$this->clsId, ...$pieces, $this->sepId];
        $n = count($ids);

        return new Encoding(
            $ids,
            array_map($this->vocab->token(...), $ids),
            array_fill(0, $n, 0),
            array_fill(0, $n, 1),
        );
    }

    /**
     * Encode several texts and pad them all to the length of the longest.
     *
     * Padding uses [PAD] (id 0) on the right, with attention mask 0.
     *
     * @param list<string> $texts     UTF-8 inputs.
     * @param int|null     $maxLength Per-text maximum length; null uses the default.
     *
     * @return list<Encoding> Same order as $texts, all of equal length.
     */
    public function encodeBatch(array $texts, ?int $maxLength = null): array
    {
        $encodings = array_map(fn (string $t) => $this->encode($t, $maxLength), array_values($texts));
        if ($encodings === []) {
            return [];
        }
        $longest = max(array_map(static fn (Encoding $e) => $e->length(), $encodings));

        return array_map(fn (Encoding $e) => $e->padTo($longest, $this->padId), $encodings);
    }

    /**
     * Turn ids back into text, for inspection.
     *
     * Joins pieces with spaces, glues "##" pieces to the previous one, and
     * applies the same punctuation clean-up as Hugging Face's WordPiece decoder.
     * Lowercasing and accent stripping cannot be undone.
     *
     * @param list<int> $ids               Token ids, e.g. Encoding::$ids.
     * @param bool      $skipSpecialTokens Leave out [CLS], [SEP], [PAD], [MASK] and [UNK].
     *
     * @return string Reconstructed text (lowercased, without accents).
     */
    public function decode(array $ids, bool $skipSpecialTokens = true): string
    {
        $special = array_flip($this->specialIds);
        $words = [];
        foreach ($ids as $id) {
            if ($skipSpecialTokens && isset($special[$id])) {
                continue;
            }
            $token = $this->vocab->token($id);
            if (str_starts_with($token, '##') && $words !== []) {
                $words[] = array_pop($words) . substr($token, 2);
            } else {
                $words[] = $token;
            }
        }

        return strtr(implode(' ', $words), [
            ' .' => '.', ' ?' => '?', ' !' => '!', ' ,' => ',', " ' " => "'",
            " n't" => "n't", " 'm" => "'m", ' do not' => " don't",
            " 's" => "'s", " 've" => "'ve", " 're" => "'re",
        ]);
    }

    /**
     * Split the raw text around literal special tokens.
     *
     * Hugging Face matches special tokens in the raw text before normalisation,
     * so "a [SEP] b" yields the real [SEP] id rather than "[", "sep", "]".
     *
     * @param string $text Raw (not yet normalised) input text.
     *
     * @return list<string|int> Text segments (string) and special-token ids (int).
     */
    private function segments(string $text): array
    {
        if ($this->specialPattern === null || !str_contains($text, '[')) {
            return [$text];
        }

        $out = [];
        foreach (preg_split($this->specialPattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            // With DELIM_CAPTURE, odd indexes are the captured special tokens.
            $out[] = $i % 2 === 1 ? $this->specialIds[$part] : $part;
        }

        return $out;
    }

    /**
     * Decode a JSON object file; a missing file yields [].
     *
     * @param string $path Path to the JSON file.
     *
     * @return array<string, mixed> Decoded object, or [] if the file is missing.
     */
    private static function readJson(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return is_array($data) ? $data : [];
    }
}
