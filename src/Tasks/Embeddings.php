<?php

declare(strict_types=1);

namespace MinilmPhp\Tasks;

use InvalidArgumentException;
use MinilmPhp\Model\MiniLM;

/**
 * Sentence embeddings as an application service.
 *
 * Wraps MiniLM with an in-memory cache (a forward pass takes ~0.2–0.5 s with
 * JIT, a cache hit microseconds) and with a compact binary format for storing
 * vectors in a database or file: 384 floats → 1,536 bytes.
 *
 * Example:
 *
 *   $embeddings = new Embeddings(MiniLM::load('models/all-minilm-l6-v2'));
 *   $v = $embeddings->embed('The weather is lovely today.');
 *   $db->insert(['text' => $text, 'vector' => Embeddings::toBinary($v)]);
 */
final class Embeddings
{
    /** @var array<string, list<float>> Text => embedding, least recently used first. */
    private array $cache = [];

    /**
     * @param MiniLM $model     The loaded model.
     * @param int    $cacheSize Maximum number of cached embeddings; 0 disables caching.
     *
     * @throws InvalidArgumentException If $cacheSize is negative.
     */
    public function __construct(
        private readonly MiniLM $model,
        private readonly int $cacheSize = 1000,
    ) {
        if ($cacheSize < 0) {
            throw new InvalidArgumentException('cacheSize must be ≥ 0');
        }
    }

    /**
     * Embed one text, using the cache when possible.
     *
     * @param string $text Any UTF-8 text.
     *
     * @return list<float> Unit-length embedding of dimensions() floats.
     */
    public function embed(string $text): array
    {
        if (isset($this->cache[$text])) {
            // Move to the end: most recently used.
            $vector = $this->cache[$text];
            unset($this->cache[$text]);

            return $this->cache[$text] = $vector;
        }

        $vector = $this->model->embed($text);
        if ($this->cacheSize > 0) {
            if (count($this->cache) >= $this->cacheSize) {
                unset($this->cache[array_key_first($this->cache)]); // evict least recently used
            }
            $this->cache[$text] = $vector;
        }

        return $vector;
    }

    /**
     * Embed several texts; repeated texts are computed once.
     *
     * @param list<string> $texts Texts to embed.
     *
     * @return list<list<float>> One embedding per text, in the same order.
     */
    public function embedMany(array $texts): array
    {
        return array_map($this->embed(...), array_values($texts));
    }

    /**
     * Length of the embedding vectors.
     *
     * @return int Number of dimensions (384).
     */
    public function dimensions(): int
    {
        return $this->model->dimensions();
    }

    /**
     * Number of embeddings currently cached.
     *
     * @return int Cache entries.
     */
    public function cacheCount(): int
    {
        return count($this->cache);
    }

    /**
     * Pack a vector as little-endian float32: 4 bytes per dimension (1,536 for MiniLM).
     *
     * Float32 is the precision of the original model, so nothing meaningful is
     * lost (cosine similarities change by less than 1e-7).
     *
     * @param list<float> $vector Embedding.
     *
     * @return string Binary string, e.g. for a BLOB/BYTEA column.
     */
    public static function toBinary(array $vector): string
    {
        return $vector === [] ? '' : pack('g*', ...$vector);
    }

    /**
     * Unpack a vector produced by toBinary().
     *
     * @param string $binary Little-endian float32 bytes.
     *
     * @return list<float> The embedding.
     *
     * @throws InvalidArgumentException If the length is not a multiple of 4.
     */
    public static function fromBinary(string $binary): array
    {
        if (strlen($binary) % 4 !== 0) {
            throw new InvalidArgumentException('Binary embedding length must be a multiple of 4 bytes');
        }

        return $binary === '' ? [] : array_values(unpack('g*', $binary));
    }
}
