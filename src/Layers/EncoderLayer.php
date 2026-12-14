<?php

declare(strict_types=1);

namespace MinilmPhp\Layers;

use InvalidArgumentException;
use MinilmPhp\Model\ModelLoader;
use MinilmPhp\Tensor\Matrix;

/**
 * One transformer encoder layer (Hugging Face's BertLayer), post-LayerNorm:
 *
 *   a   = LayerNorm(x + SelfAttention(x))
 *   out = LayerNorm(a + FeedForward(a))
 *
 * all-MiniLM-L6-v2 stacks six of these.
 */
final readonly class EncoderLayer
{
    /**
     * @param Attention   $attention   Self-attention block (with residual + LayerNorm).
     * @param FeedForward $feedForward Feed-forward block (with residual + LayerNorm).
     */
    public function __construct(
        public Attention $attention,
        public FeedForward $feedForward,
    ) {
    }

    /**
     * Load one layer.
     *
     * @param ModelLoader $model Converted weights.
     * @param int         $layer Layer index, 0 to num_layers − 1.
     *
     * @return self The layer.
     */
    public static function fromLoader(ModelLoader $model, int $layer): self
    {
        return new self(Attention::fromLoader($model, $layer), FeedForward::fromLoader($model, $layer));
    }

    /**
     * Run the layer.
     *
     * @param Matrix         $x    Hidden states, shape [tokens, hidden].
     * @param list<int>|null $mask Attention mask (1 = real token, 0 = padding), or null if none.
     *
     * @return Matrix New hidden states, shape [tokens, hidden].
     *
     * @throws InvalidArgumentException If shapes or the mask length do not match.
     */
    public function forward(Matrix $x, ?array $mask = null): Matrix
    {
        return $this->feedForward->forward($this->attention->forward($x, $mask));
    }
}
