<?php

declare(strict_types=1);

namespace MinilmPhp\Model;

use InvalidArgumentException;

/**
 * BERT encoder hyper-parameters.
 *
 * Built from Hugging Face's config.json plus the sentence-transformers
 * sentence_bert_config.json (for max_seq_length). Defaults are those of
 * all-MiniLM-L6-v2.
 */
final readonly class ModelConfig
{
    /**
     * @param int    $vocabSize             WordPiece vocabulary size (rows in the word-embedding table).
     * @param int    $hiddenSize            Width of every token vector between layers.
     * @param int    $numLayers             Number of transformer encoder layers.
     * @param int    $numHeads              Attention heads per layer; must divide $hiddenSize.
     * @param int    $intermediateSize      Width of the feed-forward hidden layer.
     * @param int    $maxPositionEmbeddings Rows in the position-embedding table (hard length limit).
     * @param int    $typeVocabSize         Number of segment (token type) ids, normally 2.
     * @param float  $layerNormEps          Epsilon added to the variance in LayerNorm.
     * @param string $hiddenAct             Feed-forward activation; "gelu" means exact erf-based GELU.
     * @param int    $maxSeqLength          Max tokens per input as used by sentence-transformers (≤ $maxPositionEmbeddings).
     *
     * @throws InvalidArgumentException If $hiddenSize is not divisible by $numHeads.
     */
    public function __construct(
        public int $vocabSize = 30522,
        public int $hiddenSize = 384,
        public int $numLayers = 6,
        public int $numHeads = 12,
        public int $intermediateSize = 1536,
        public int $maxPositionEmbeddings = 512,
        public int $typeVocabSize = 2,
        public float $layerNormEps = 1e-12,
        public string $hiddenAct = 'gelu',
        public int $maxSeqLength = 256,
    ) {
        if ($hiddenSize % $numHeads !== 0) {
            throw new InvalidArgumentException('hidden_size must be divisible by num_attention_heads');
        }
    }

    /**
     * Build from decoded JSON arrays. Missing keys fall back to the all-MiniLM-L6-v2 values.
     *
     * @param array<string, mixed> $config      Decoded config.json.
     * @param array<string, mixed> $sentenceCfg Decoded sentence_bert_config.json (optional).
     *
     * @return self Configuration with defaults filled in.
     */
    public static function fromArray(array $config, array $sentenceCfg = []): self
    {
        $maxPos = (int) ($config['max_position_embeddings'] ?? 512);

        return new self(
            vocabSize: (int) ($config['vocab_size'] ?? 30522),
            hiddenSize: (int) ($config['hidden_size'] ?? 384),
            numLayers: (int) ($config['num_hidden_layers'] ?? 6),
            numHeads: (int) ($config['num_attention_heads'] ?? 12),
            intermediateSize: (int) ($config['intermediate_size'] ?? 1536),
            maxPositionEmbeddings: $maxPos,
            typeVocabSize: (int) ($config['type_vocab_size'] ?? 2),
            layerNormEps: (float) ($config['layer_norm_eps'] ?? 1e-12),
            hiddenAct: (string) ($config['hidden_act'] ?? 'gelu'),
            // The model was fine-tuned on sequences of at most 256 tokens, even
            // though it has 512 position embeddings; never exceed the table.
            maxSeqLength: min($maxPos, (int) ($sentenceCfg['max_seq_length'] ?? $maxPos)),
        );
    }

    /**
     * Load config.json (required) and sentence_bert_config.json (optional) from a directory.
     *
     * @param string $dir Model directory, without trailing slash.
     *
     * @return self Configuration read from the directory.
     *
     * @throws InvalidArgumentException If config.json is missing or not a JSON object.
     * @throws \JsonException           If a file contains invalid JSON.
     */
    public static function fromDirectory(string $dir): self
    {
        $config = self::readJson("{$dir}/config.json");
        $sentence = is_file("{$dir}/sentence_bert_config.json")
            ? self::readJson("{$dir}/sentence_bert_config.json")
            : [];

        return self::fromArray($config, $sentence);
    }

    /**
     * Width of each attention head (384 / 12 = 32 for MiniLM).
     *
     * @return int Number of dimensions per attention head.
     */
    public function headSize(): int
    {
        return intdiv($this->hiddenSize, $this->numHeads);
    }

    /**
     * Every tensor the encoder needs, with its expected shape, in forward-pass order.
     *
     * Names follow Hugging Face's BertModel without the "bert." prefix. Linear
     * weights use the PyTorch layout [out_features, in_features], so a layer
     * computes y = x · Wᵀ + b. The pooler is not listed: sentence-transformers
     * uses mean pooling, not BERT's [CLS] pooler.
     *
     * @return array<string, list<int>> Tensor name => shape, in forward-pass order.
     */
    public function expectedTensors(): array
    {
        $h = $this->hiddenSize;
        $i = $this->intermediateSize;

        // Input embeddings: token + position + segment, then LayerNorm.
        $t = [
            'embeddings.word_embeddings.weight' => [$this->vocabSize, $h],
            'embeddings.position_embeddings.weight' => [$this->maxPositionEmbeddings, $h],
            'embeddings.token_type_embeddings.weight' => [$this->typeVocabSize, $h],
            'embeddings.LayerNorm.weight' => [$h],
            'embeddings.LayerNorm.bias' => [$h],
        ];

        // 16 tensors per encoder layer.
        for ($l = 0; $l < $this->numLayers; $l++) {
            $p = "encoder.layer.{$l}.";

            // Self-attention: Q, K, V projections (all heads packed in one matrix).
            foreach (['query', 'key', 'value'] as $proj) {
                $t["{$p}attention.self.{$proj}.weight"] = [$h, $h];
                $t["{$p}attention.self.{$proj}.bias"] = [$h];
            }

            // Attention output projection + residual LayerNorm.
            $t["{$p}attention.output.dense.weight"] = [$h, $h];
            $t["{$p}attention.output.dense.bias"] = [$h];
            $t["{$p}attention.output.LayerNorm.weight"] = [$h];
            $t["{$p}attention.output.LayerNorm.bias"] = [$h];

            // Feed-forward: expand to intermediate size (GELU), project back, residual LayerNorm.
            $t["{$p}intermediate.dense.weight"] = [$i, $h];
            $t["{$p}intermediate.dense.bias"] = [$i];
            $t["{$p}output.dense.weight"] = [$h, $i];
            $t["{$p}output.dense.bias"] = [$h];
            $t["{$p}output.LayerNorm.weight"] = [$h];
            $t["{$p}output.LayerNorm.bias"] = [$h];
        }

        return $t;
    }

    /**
     * Read and decode a JSON object file.
     *
     * @param string $path Path to the JSON file.
     *
     * @return array<string, mixed> Decoded JSON object.
     *
     * @throws InvalidArgumentException If the file is missing or not a JSON object.
     * @throws \JsonException           On invalid JSON.
     */
    private static function readJson(string $path): array
    {
        if (!is_file($path)) {
            throw new InvalidArgumentException("Missing file: {$path}");
        }
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new InvalidArgumentException("Expected a JSON object in {$path}");
        }

        return $data;
    }
}
