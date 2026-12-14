<?php

declare(strict_types=1);

namespace MinilmPhp\Tensor;

use InvalidArgumentException;

/**
 * Operations on single vectors (list<float>), such as sentence embeddings.
 */
final class Vector
{
    /**
     * Dot product Σ aᵢ·bᵢ. For unit-length vectors this is the cosine similarity.
     *
     * @param list<float> $a First vector.
     * @param list<float> $b Second vector, same length.
     *
     * @return float The dot product.
     *
     * @throws InvalidArgumentException If the lengths differ.
     */
    public static function dot(array $a, array $b): float
    {
        if (count($a) !== count($b)) {
            throw new InvalidArgumentException('Vector::dot: lengths ' . count($a) . ' and ' . count($b) . ' differ');
        }
        $s = 0.0;
        foreach ($a as $k => $v) {
            $s += $v * $b[$k];
        }

        return $s;
    }

    /**
     * Euclidean (L2) length √(Σ aᵢ²).
     *
     * @param list<float> $a The vector.
     *
     * @return float Its length, ≥ 0.
     */
    public static function norm(array $a): float
    {
        $s = 0.0;
        foreach ($a as $v) {
            $s += $v * $v;
        }

        return sqrt($s);
    }

    /**
     * Scale to unit length, like torch.nn.functional.normalize(p=2).
     *
     * As in PyTorch, the length is clamped to at least $eps, so a zero vector
     * stays zero instead of producing NaN.
     *
     * @param list<float> $a   The vector.
     * @param float       $eps Smallest length divided by (1e-12, PyTorch's default).
     *
     * @return list<float> a / max(‖a‖, eps).
     */
    public static function normalize(array $a, float $eps = 1e-12): array
    {
        $inv = 1.0 / max(self::norm($a), $eps);
        $out = [];
        foreach ($a as $v) {
            $out[] = $v * $inv;
        }

        return $out;
    }

    /**
     * Cosine similarity a·b / (‖a‖·‖b‖), in [−1, 1]. Works for vectors of any length.
     *
     * @param list<float> $a First vector.
     * @param list<float> $b Second vector, same length.
     *
     * @return float Cosine of the angle between them; 0 if either is the zero vector.
     *
     * @throws InvalidArgumentException If the lengths differ.
     */
    public static function cosine(array $a, array $b): float
    {
        $den = self::norm($a) * self::norm($b);

        return $den > 0.0 ? self::dot($a, $b) / $den : 0.0;
    }
}
