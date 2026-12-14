<?php

declare(strict_types=1);

namespace MinilmPhp\Layers;

use InvalidArgumentException;
use MinilmPhp\Model\ModelLoader;
use MinilmPhp\Tensor\Activation;
use MinilmPhp\Tensor\Matrix;
use MinilmPhp\Tensor\Operations;

/**
 * Position-wise feed-forward block of a BERT layer, with its residual
 * connection and LayerNorm (Hugging Face's BertIntermediate + BertOutput).
 *
 *   h      = GELU(x·W₁ᵀ + b₁)              [N, 1536]   expand ×4
 *   output = LayerNorm(h·W₂ᵀ + b₂ + x)     [N, 384]    project back, add residual
 *
 * Applied to each token independently. Holds ~75% of each layer's
 * multiply-adds, so it dominates the run time.
 */
final readonly class FeedForward
{
    /**
     * @param Matrix      $intermediate     Expansion weight [intermediate, hidden].
     * @param list<float> $intermediateBias Expansion bias [intermediate].
     * @param Matrix      $output           Projection weight [hidden, intermediate].
     * @param list<float> $outputBias       Projection bias [hidden].
     * @param LayerNorm   $layerNorm        Normalisation applied to output + residual.
     */
    public function __construct(
        private Matrix $intermediate,
        private array $intermediateBias,
        private Matrix $output,
        private array $outputBias,
        private LayerNorm $layerNorm,
    ) {
    }

    /**
     * Load the feed-forward block of one encoder layer.
     *
     * @param ModelLoader $model Converted weights.
     * @param int         $layer Layer index, 0 to num_layers − 1.
     *
     * @return self The feed-forward block.
     */
    public static function fromLoader(ModelLoader $model, int $layer): self
    {
        $p = "encoder.layer.{$layer}.";

        return new self(
            $model->matrix("{$p}intermediate.dense.weight"),
            $model->vector("{$p}intermediate.dense.bias"),
            $model->matrix("{$p}output.dense.weight"),
            $model->vector("{$p}output.dense.bias"),
            LayerNorm::fromLoader($model, "{$p}output.LayerNorm"),
        );
    }

    /**
     * Expand, apply GELU, project back, add the residual and normalise.
     *
     * @param Matrix $x Hidden states, shape [tokens, hidden].
     *
     * @return Matrix New hidden states, shape [tokens, hidden].
     *
     * @throws InvalidArgumentException If the feature count does not match the weights.
     */
    public function forward(Matrix $x): Matrix
    {
        $h = Activation::gelu(Operations::linear($x, $this->intermediate, $this->intermediateBias));

        return $this->layerNorm->forward(Operations::add(Operations::linear($h, $this->output, $this->outputBias), $x));
    }
}
