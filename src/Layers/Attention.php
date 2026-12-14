<?php

declare(strict_types=1);

namespace MinilmPhp\Layers;

use InvalidArgumentException;
use MinilmPhp\Model\ModelLoader;
use MinilmPhp\Tensor\Matrix;
use MinilmPhp\Tensor\Operations;

/**
 * Multi-head self-attention block of a BERT layer, with its residual
 * connection and LayerNorm (Hugging Face's BertAttention).
 *
 *   Q, K, V   = x·Wqᵀ + bq,  x·Wkᵀ + bk,  x·Wvᵀ + bv          [N, 384] each
 *   per head h (12 heads of 32 features, columns 32h … 32h+31):
 *     scores  = Q_h · K_hᵀ / √32                              [N, N]
 *     P       = softmax(scores) over keys, padding masked     [N, N]
 *     ctx_h   = P · V_h                                       [N, 32]
 *   context   = concat(ctx_0 … ctx_11)                        [N, 384]
 *   output    = LayerNorm(context·Woᵀ + bo + x)               [N, 384]
 *
 * Every token attends to every other (bidirectional); padded positions
 * are hidden from all queries by the attention mask.
 */
final readonly class Attention
{
    /**
     * @param Matrix      $query       Query weight [hidden, hidden].
     * @param list<float> $queryBias   Query bias [hidden].
     * @param Matrix      $key         Key weight [hidden, hidden].
     * @param list<float> $keyBias     Key bias [hidden].
     * @param Matrix      $value       Value weight [hidden, hidden].
     * @param list<float> $valueBias   Value bias [hidden].
     * @param Matrix      $output      Output projection weight [hidden, hidden].
     * @param list<float> $outputBias  Output projection bias [hidden].
     * @param LayerNorm   $layerNorm   Normalisation applied to output + residual.
     * @param int         $numHeads    Number of attention heads (12).
     *
     * @throws InvalidArgumentException If the hidden size is not divisible by $numHeads.
     */
    public function __construct(
        private Matrix $query,
        private array $queryBias,
        private Matrix $key,
        private array $keyBias,
        private Matrix $value,
        private array $valueBias,
        private Matrix $output,
        private array $outputBias,
        private LayerNorm $layerNorm,
        private int $numHeads,
    ) {
        if ($numHeads < 1 || $query->rows % $numHeads !== 0) {
            throw new InvalidArgumentException("Attention: hidden size {$query->rows} is not divisible by {$numHeads} heads");
        }
    }

    /**
     * Load the attention block of one encoder layer.
     *
     * @param ModelLoader $model Converted weights.
     * @param int         $layer Layer index, 0 to num_layers − 1.
     *
     * @return self The attention block.
     */
    public static function fromLoader(ModelLoader $model, int $layer): self
    {
        $p = "encoder.layer.{$layer}.attention.";

        return new self(
            $model->matrix("{$p}self.query.weight"),
            $model->vector("{$p}self.query.bias"),
            $model->matrix("{$p}self.key.weight"),
            $model->vector("{$p}self.key.bias"),
            $model->matrix("{$p}self.value.weight"),
            $model->vector("{$p}self.value.bias"),
            $model->matrix("{$p}output.dense.weight"),
            $model->vector("{$p}output.dense.bias"),
            LayerNorm::fromLoader($model, "{$p}output.LayerNorm"),
            $model->config()->numHeads,
        );
    }

    /**
     * Run self-attention, the output projection, the residual connection and LayerNorm.
     *
     * @param Matrix         $x    Hidden states, shape [tokens, hidden].
     * @param list<int>|null $mask Attention mask, one entry per token: 1 = real, 0 = padding
     *                             (never attended to). Null means every token is real.
     *
     * @return Matrix New hidden states, shape [tokens, hidden].
     *
     * @throws InvalidArgumentException If shapes or the mask length do not match.
     */
    public function forward(Matrix $x, ?array $mask = null): Matrix
    {
        $q = Operations::linear($x, $this->query, $this->queryBias);
        $k = Operations::linear($x, $this->key, $this->keyBias);
        $v = Operations::linear($x, $this->value, $this->valueBias);

        $headSize = intdiv($q->cols, $this->numHeads);
        $scale = 1.0 / sqrt($headSize);

        $heads = [];
        for ($h = 0; $h < $this->numHeads; $h++) {
            $start = $h * $headSize;
            $qh = Operations::sliceColumns($q, $start, $headSize);
            $kh = Operations::sliceColumns($k, $start, $headSize);
            $vh = Operations::sliceColumns($v, $start, $headSize);

            // Scaled dot-product attention; the mask removes padding keys from every row.
            $probs = Operations::softmaxRows(Operations::scale(Operations::matmulTransposed($qh, $kh), $scale), $mask);
            // P · V_h, computed as P · (V_hᵀ)ᵀ to use the A·Bᵀ kernel.
            $heads[] = Operations::matmulTransposed($probs, Operations::transpose($vh));
        }

        $projected = Operations::linear(Operations::concatColumns($heads), $this->output, $this->outputBias);

        return $this->layerNorm->forward(Operations::add($projected, $x));
    }
}
