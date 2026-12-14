<?php

declare(strict_types=1);

namespace MinilmPhp\Pooling;

use MinilmPhp\Tensor\Vector;

/**
 * L2 normalisation: scales a sentence vector to unit length.
 *
 * This is sentence-transformers' Normalize module (2_Normalize in
 * modules.json), which all-MiniLM-L6-v2 applies after pooling. With unit
 * vectors, cosine similarity is just a dot product.
 */
final class Normalize
{
    /**
     * Scale to unit length.
     *
     * @param list<float> $vector Pooled sentence vector.
     *
     * @return list<float> The same direction with length 1 (a zero vector stays zero).
     */
    public function apply(array $vector): array
    {
        return Vector::normalize($vector);
    }
}
