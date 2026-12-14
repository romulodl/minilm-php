<?php

declare(strict_types=1);

namespace MinilmPhp\Layers;

use InvalidArgumentException;
use MinilmPhp\Model\ModelLoader;
use MinilmPhp\Tensor\Matrix;
use MinilmPhp\Tensor\Operations;

/**
 * Layer normalisation with learned scale (gamma) and shift (beta).
 *
 * y = (x − mean) / √(variance + eps) · gamma + beta, per token row.
 *
 * BERT applies one after the embeddings and two in every encoder layer
 * (after attention and after the feed-forward block, each on a residual sum).
 */
final readonly class LayerNorm
{
    /**
     * @param list<float> $gamma Scale, one value per feature (checkpoint name "….LayerNorm.weight").
     * @param list<float> $beta  Shift, one value per feature ("….LayerNorm.bias").
     * @param float       $eps   Added to the variance for numerical stability (1e-12 in MiniLM).
     *
     * @throws InvalidArgumentException If gamma and beta differ in length.
     */
    public function __construct(
        public array $gamma,
        public array $beta,
        public float $eps = 1e-12,
    ) {
        if (count($gamma) !== count($beta)) {
            throw new InvalidArgumentException('LayerNorm: gamma and beta must have the same length');
        }
    }

    /**
     * Load the parameters stored under a checkpoint prefix.
     *
     * @param ModelLoader $model  Converted weights.
     * @param string      $prefix Name prefix, e.g. "encoder.layer.0.output.LayerNorm".
     *
     * @return self The layer.
     */
    public static function fromLoader(ModelLoader $model, string $prefix): self
    {
        return new self(
            $model->vector("{$prefix}.weight"),
            $model->vector("{$prefix}.bias"),
            $model->config()->layerNormEps,
        );
    }

    /**
     * Normalise every row.
     *
     * @param Matrix $x Input, shape [tokens, features].
     *
     * @return Matrix Normalised output, same shape.
     *
     * @throws InvalidArgumentException If the feature count does not match the parameters.
     */
    public function forward(Matrix $x): Matrix
    {
        return Operations::layerNorm($x, $this->gamma, $this->beta, $this->eps);
    }
}
