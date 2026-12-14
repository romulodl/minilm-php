<?php

declare(strict_types=1);

namespace MinilmPhp\Tensor;

use InvalidArgumentException;

/**
 * A dense 2-D matrix of floats, stored as a list of rows.
 *
 * Every tensor in the encoder is 2-D: activations are [tokens, features]
 * and Linear weights are [out_features, in_features]. 1-D tensors (biases,
 * LayerNorm parameters) are plain list<float> vectors.
 *
 * Why rows of PHP arrays: benchmarks of the hot loop (a 16 × 384 · 384 × 1536
 * multiply) showed that iterating a row with foreach is the fastest access
 * pattern in PHP, with or without JIT. Flat arrays with index arithmetic and
 * SplFixedArray were 10–60% slower.
 *
 * Instances are immutable; every operation in Operations returns a new Matrix.
 */
final readonly class Matrix
{
    /**
     * Wrap existing rows without copying or validating them.
     *
     * Intended for Operations, which always produces well-formed data. Use
     * fromRows() when the data comes from elsewhere.
     *
     * @param list<list<float>> $data Rows; each has exactly $cols elements.
     * @param int               $rows Number of rows (count($data)).
     * @param int               $cols Number of columns per row.
     */
    public function __construct(
        public array $data,
        public int $rows,
        public int $cols,
    ) {
    }

    /**
     * Build from a list of equally long rows, validating the shape.
     *
     * Integers are accepted and converted to floats.
     *
     * @param list<list<float|int>> $rows Row-major data; may be empty.
     *
     * @return self The matrix.
     *
     * @throws InvalidArgumentException If rows differ in length or are not lists.
     */
    public static function fromRows(array $rows): self
    {
        $rows = array_values($rows);
        $cols = $rows === [] ? 0 : count($rows[0]);
        $data = [];
        foreach ($rows as $i => $row) {
            if (!is_array($row) || !array_is_list($row) || count($row) !== $cols) {
                throw new InvalidArgumentException("Row {$i} must be a list of {$cols} numbers");
            }
            $data[] = array_map('floatval', $row);
        }

        return new self($data, count($data), $cols);
    }

    /**
     * Build from a flat row-major list, as returned by ModelLoader::floats().
     *
     * @param list<float> $values Row-major values; exactly $rows × $cols of them.
     * @param int         $rows   Number of rows.
     * @param int         $cols   Number of columns.
     *
     * @return self The matrix.
     *
     * @throws InvalidArgumentException If the value count does not match the shape.
     */
    public static function fromFlat(array $values, int $rows, int $cols): self
    {
        if ($rows < 0 || $cols < 0 || count($values) !== $rows * $cols) {
            throw new InvalidArgumentException(sprintf(
                'Cannot shape %d values as [%d, %d]',
                count($values),
                $rows,
                $cols,
            ));
        }
        $data = $rows === 0 ? [] : ($cols === 0 ? array_fill(0, $rows, []) : array_chunk($values, $cols));

        return new self($data, $rows, $cols);
    }

    /**
     * A matrix of zeros.
     *
     * @param int $rows Number of rows.
     * @param int $cols Number of columns.
     *
     * @return self The zero matrix.
     */
    public static function zeros(int $rows, int $cols): self
    {
        return new self($rows === 0 ? [] : array_fill(0, $rows, array_fill(0, $cols, 0.0)), $rows, $cols);
    }

    /**
     * Shape as [rows, cols], matching ModelLoader::shape().
     *
     * @return array{int, int} Number of rows and columns.
     */
    public function shape(): array
    {
        return [$this->rows, $this->cols];
    }

    /**
     * One row.
     *
     * @param int $i Row index, 0 to rows − 1.
     *
     * @return list<float> The row's values.
     *
     * @throws InvalidArgumentException If $i is out of range.
     */
    public function row(int $i): array
    {
        return $this->data[$i] ?? throw new InvalidArgumentException("Row {$i} out of range [0, {$this->rows})");
    }

    /**
     * One element.
     *
     * @param int $i Row index.
     * @param int $j Column index.
     *
     * @return float The value at (i, j).
     *
     * @throws InvalidArgumentException If either index is out of range.
     */
    public function get(int $i, int $j): float
    {
        if ($j < 0 || $j >= $this->cols) {
            throw new InvalidArgumentException("Column {$j} out of range [0, {$this->cols})");
        }

        return $this->row($i)[$j];
    }

    /**
     * The data as nested lists, row-major.
     *
     * @return list<list<float>> Rows of values.
     */
    public function toArray(): array
    {
        return $this->data;
    }
}
