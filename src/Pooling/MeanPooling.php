<?php

declare(strict_types=1);

namespace MinilmPhp\Pooling;

use InvalidArgumentException;
use MinilmPhp\Tensor\Matrix;

/**
 * Mean pooling: averages the token vectors into one sentence vector.
 *
 *   sentence[d] = Σᵢ mask[i] · hidden[i][d]  /  max(Σᵢ mask[i], 1e-9)
 *
 * This is sentence-transformers' Pooling module with
 * pooling_mode_mean_tokens = true, the setting all-MiniLM-L6-v2 uses
 * (1_Pooling/config.json). The [CLS] and [SEP] tokens are real tokens
 * (mask 1) and are included in the average; only padding is excluded.
 */
final class MeanPooling
{
    /** Lower bound on the token count, as in sentence-transformers (avoids division by 0). */
    private const MIN_COUNT = 1e-9;

    /**
     * Average the token vectors, ignoring padded positions.
     *
     * @param Matrix         $hidden        Token vectors from the encoder, shape [tokens, dim].
     * @param list<int>|null $attentionMask 1 = include the token, 0 = padding; null includes all.
     *
     * @return list<float> The sentence vector, length dim.
     *
     * @throws InvalidArgumentException If the mask length does not match the token count.
     */
    public function pool(Matrix $hidden, ?array $attentionMask = null): array
    {
        if ($attentionMask !== null && count($attentionMask) !== $hidden->rows) {
            throw new InvalidArgumentException('MeanPooling: mask length ' . count($attentionMask) . " does not match {$hidden->rows} tokens");
        }

        $sum = array_fill(0, $hidden->cols, 0.0);
        $count = 0;
        foreach ($hidden->data as $i => $row) {
            if ($attentionMask !== null && !$attentionMask[$i]) {
                continue;
            }
            foreach ($row as $k => $v) {
                $sum[$k] += $v;
            }
            $count++;
        }

        $inv = 1.0 / max($count, self::MIN_COUNT);
        foreach ($sum as $k => $v) {
            $sum[$k] = $v * $inv;
        }

        return $sum;
    }

    /**
     * Check that a sentence-transformers pooling configuration asks for plain mean pooling.
     *
     * @param array<string, mixed> $config Decoded 1_Pooling/config.json (pooling_config.json after conversion).
     *
     * @throws InvalidArgumentException If another or an additional pooling mode is enabled.
     */
    public static function assertSupported(array $config): void
    {
        $modes = array_keys(array_filter($config, static fn ($v, $k) => str_starts_with((string) $k, 'pooling_mode_') && $v === true, ARRAY_FILTER_USE_BOTH));
        if ($modes !== [] && $modes !== ['pooling_mode_mean_tokens']) {
            throw new InvalidArgumentException('Only mean pooling is supported; config enables: ' . implode(', ', $modes));
        }
    }
}
