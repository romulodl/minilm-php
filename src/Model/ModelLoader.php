<?php

declare(strict_types=1);

namespace MinilmPhp\Model;

use InvalidArgumentException;
use MinilmPhp\Tensor\Matrix;
use RuntimeException;

/**
 * Reads model weights produced by WeightConverter.
 *
 * The index (weights.php) is loaded on construction; tensor data in
 * weights.bin is read only when asked for. Tensors are returned as flat,
 * zero-indexed, row-major lists of floats: for a [rows, cols] tensor, element
 * (r, c) is at index r * cols + c.
 *
 * Memory: PHP stores each float in a 16-byte slot, and array capacity is
 * rounded up to a power of two, so a decoded tensor takes up to ~7x its F32
 * size on disk. Large lookup tables, above all the 30,522 x 384 word-embedding
 * table (~330 MB if fully decoded), should therefore be read with rows(), which
 * decodes only the rows needed for the current tokens.
 *
 * Example:
 *
 *   $model = ModelLoader::load('models/all-minilm-l6-v2');
 *   $wq    = $model->floats('encoder.layer.0.attention.self.query.weight'); // 147,456 floats
 *   $emb   = $model->rows('embeddings.word_embeddings.weight', [101, 7592, 102]);
 */
final class ModelLoader
{
    /** @var resource Open read-only handle to weights.bin. */
    private $handle;

    /**
     * Use load() to construct.
     *
     * @param string   $directory Converted model directory.
     * @param resource $handle    Open handle to weights.bin (ownership is transferred).
     * @param array<string, array{shape: list<int>, offset: int, length: int}> $tensors Index from weights.php.
     * @param ModelConfig $config Architecture parsed from config.json.
     */
    private function __construct(
        private readonly string $directory,
        $handle,
        private readonly array $tensors,
        private readonly ModelConfig $config,
    ) {
        $this->handle = $handle;
    }

    /**
     * Open a converted model directory.
     *
     * Always checks the format version and that weights.bin has the size the
     * index expects (catches truncated or stale files cheaply).
     *
     * @param string $directory      Directory written by WeightConverter.
     * @param bool   $verifyChecksum Also SHA-256 the whole weights.bin against the index (reads ~90 MB).
     *
     * @return self Loader ready to read tensors.
     *
     * @throws InvalidArgumentException If the directory holds no converted model.
     * @throws RuntimeException         If the files are from another format version, truncated or corrupt.
     */
    public static function load(string $directory, bool $verifyChecksum = false): self
    {
        $directory = rtrim($directory, '/');
        $indexPath = "{$directory}/weights.php";
        $binPath = "{$directory}/weights.bin";
        if (!is_file($indexPath) || !is_file($binPath)) {
            throw new InvalidArgumentException(
                "No converted model in {$directory}; run tools/convert-weights.php first"
            );
        }

        // weights.php is plain PHP returning an array, so OPcache caches it.
        $manifest = require $indexPath;
        if (!is_array($manifest) || ($manifest['format'] ?? null) !== WeightConverter::FORMAT_VERSION) {
            throw new RuntimeException("Unsupported weights format in {$indexPath}");
        }
        if (filesize($binPath) !== $manifest['total_bytes']) {
            throw new RuntimeException("weights.bin size does not match index (truncated or stale file?)");
        }
        if ($verifyChecksum && hash_file('sha256', $binPath) !== $manifest['weights_sha256']) {
            throw new RuntimeException('weights.bin checksum mismatch');
        }

        $handle = fopen($binPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Cannot open {$binPath}");
        }

        return new self($directory, $handle, $manifest['tensors'], ModelConfig::fromDirectory($directory));
    }

    /**
     * Release the weights.bin handle.
     */
    public function __destruct()
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /**
     * Architecture hyper-parameters from the copied config.json.
     *
     * @return ModelConfig Model hyper-parameters.
     */
    public function config(): ModelConfig
    {
        return $this->config;
    }

    /**
     * The converted model directory (also holds vocab.txt and the tokenizer files).
     *
     * @return string Directory path, without trailing slash.
     */
    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * All tensor names, in storage (forward-pass) order.
     *
     * @return list<string> Tensor names.
     */
    public function names(): array
    {
        return array_keys($this->tensors);
    }

    /**
     * Whether a tensor with this name exists.
     *
     * @param string $name Tensor name, e.g. "embeddings.LayerNorm.weight".
     *
     * @return bool True if the tensor is in the index.
     */
    public function has(string $name): bool
    {
        return isset($this->tensors[$name]);
    }

    /**
     * Shape of a tensor, e.g. [1536, 384].
     *
     * @param string $name Tensor name.
     *
     * @return list<int> Dimensions, outermost first.
     *
     * @throws InvalidArgumentException If the tensor does not exist.
     */
    public function shape(string $name): array
    {
        return $this->entry($name)['shape'];
    }

    /**
     * Decode a whole tensor as a flat row-major list.
     *
     * @param string $name Tensor name, e.g. "encoder.layer.0.attention.self.query.weight".
     *
     * @return list<float> All elements, row-major.
     *
     * @throws InvalidArgumentException If the tensor does not exist.
     * @throws RuntimeException         On I/O errors.
     */
    public function floats(string $name): array
    {
        $entry = $this->entry($name);

        return $this->decode($entry['offset'], $entry['length']);
    }

    /**
     * Decode a 2-D tensor as a Matrix, e.g. a Linear weight [out_features, in_features].
     *
     * @param string $name 2-D tensor name, e.g. "encoder.layer.0.intermediate.dense.weight".
     *
     * @return Matrix The tensor, one Matrix row per tensor row.
     *
     * @throws InvalidArgumentException If the tensor is missing or not 2-D.
     * @throws RuntimeException         On I/O errors.
     */
    public function matrix(string $name): Matrix
    {
        $shape = $this->shape($name);
        if (count($shape) !== 2) {
            throw new InvalidArgumentException("{$name} is not a 2-D tensor");
        }

        [$rows, $cols] = $shape;
        $entry = $this->entry($name);
        if ($rows <= 0 || $cols <= 0 || $entry['length'] !== $rows * $cols * 4) {
            return Matrix::fromFlat($this->floats($name), $rows, $cols);
        }

        // Unpack directly into rows. A tensor-sized flat array would have to
        // be reindexed and then copied again by array_chunk().
        $bytes = $this->readBytes($entry['offset'], $entry['length']);
        $format = 'g' . $cols;
        $data = [];
        for ($i = 0; $i < $rows; ++$i) {
            $data[] = array_values(unpack($format, $bytes, $i * $cols * 4));
        }

        return new Matrix($data, $rows, $cols);
    }

    /**
     * Decode a 1-D tensor, e.g. a bias or LayerNorm parameter.
     *
     * @param string $name 1-D tensor name, e.g. "encoder.layer.0.output.dense.bias".
     *
     * @return list<float> The values.
     *
     * @throws InvalidArgumentException If the tensor is missing or not 1-D.
     * @throws RuntimeException         On I/O errors.
     */
    public function vector(string $name): array
    {
        if (count($this->shape($name)) !== 1) {
            throw new InvalidArgumentException("{$name} is not a 1-D tensor");
        }

        return $this->floats($name);
    }

    /**
     * Selected rows of a 2-D tensor as a Matrix: an embedding lookup.
     *
     * @param string    $name 2-D tensor name, e.g. "embeddings.word_embeddings.weight".
     * @param list<int> $ids  Row indices (token ids, positions, ...).
     *
     * @return Matrix Shape [count($ids), columns], rows in the order given.
     *
     * @throws InvalidArgumentException If the tensor is missing, not 2-D, or an id is out of range.
     * @throws RuntimeException         On I/O errors.
     */
    public function rowsMatrix(string $name, array $ids): Matrix
    {
        return new Matrix($this->rows($name, $ids), count($ids), $this->shape($name)[1]);
    }

    /**
     * Decode selected rows of a 2-D tensor: an embedding lookup.
     *
     * Each row is read with one seek + read, so cost is proportional to
     * count($ids), not to the table size. Duplicate ids are allowed.
     *
     * @param string    $name 2-D tensor name, e.g. "embeddings.word_embeddings.weight".
     * @param list<int> $ids  Row indices (token ids, positions, ...).
     *
     * @return list<list<float>> One row per id, in the order given.
     *
     * @throws InvalidArgumentException If the tensor is missing, not 2-D, or an id is out of range.
     * @throws RuntimeException         On I/O errors.
     */
    public function rows(string $name, array $ids): array
    {
        $entry = $this->entry($name);
        if (count($entry['shape']) !== 2) {
            throw new InvalidArgumentException("{$name} is not a 2-D tensor");
        }
        [$numRows, $width] = $entry['shape'];
        $rowBytes = $width * 4; // F32

        $out = [];
        foreach ($ids as $id) {
            if ($id < 0 || $id >= $numRows) {
                throw new InvalidArgumentException("Row {$id} out of range for {$name} ({$numRows} rows)");
            }
            $out[] = $this->decode($entry['offset'] + $id * $rowBytes, $rowBytes);
        }

        return $out;
    }

    /**
     * Decode a single row of a 2-D tensor. Shorthand for rows($name, [$id])[0].
     *
     * @param string $name 2-D tensor name.
     * @param int    $id   Row index.
     *
     * @return list<float> The row's values.
     *
     * @throws InvalidArgumentException If the tensor is missing, not 2-D, or $id is out of range.
     */
    public function row(string $name, int $id): array
    {
        return $this->rows($name, [$id])[0];
    }

    /**
     * Index entry for a tensor.
     *
     * @param string $name Tensor name.
     *
     * @return array{shape: list<int>, offset: int, length: int} Shape plus byte offset and length in weights.bin.
     *
     * @throws InvalidArgumentException If the tensor does not exist.
     */
    private function entry(string $name): array
    {
        return $this->tensors[$name] ?? throw new InvalidArgumentException("Tensor not found: {$name}");
    }

    /**
     * Read $length bytes at absolute $offset in weights.bin and decode them as F32.
     *
     * @param int $offset Absolute byte offset in weights.bin.
     * @param int $length Number of bytes to read; a multiple of 4.
     *
     * @return list<float> Decoded values.
     *
     * @throws RuntimeException On seek/read errors.
     */
    private function decode(int $offset, int $length): array
    {
        // 'g*' = little-endian F32; unpack() keys start at 1.
        return array_values(unpack('g*', $this->readBytes($offset, $length)));
    }

    private function readBytes(int $offset, int $length): string
    {
        if ($length === 0) {
            return '';
        }
        if (fseek($this->handle, $offset) !== 0) {
            throw new RuntimeException('Seek failed in weights.bin');
        }

        // fread() may return short reads; loop until the buffer is complete.
        $bytes = '';
        while (strlen($bytes) < $length) {
            $chunk = fread($this->handle, $length - strlen($bytes));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Unexpected end of weights.bin');
            }
            $bytes .= $chunk;
        }

        return $bytes;
    }
}
