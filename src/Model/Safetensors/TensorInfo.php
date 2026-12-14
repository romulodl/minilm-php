<?php

declare(strict_types=1);

namespace MinilmPhp\Model\Safetensors;

/**
 * Metadata for one tensor inside a safetensors file (no data is held here).
 *
 * Offsets are relative to the start of the data section, i.e. the first byte
 * after the 8-byte length prefix and the JSON header. SafetensorsReader adds
 * the data-section start when seeking.
 */
final readonly class TensorInfo
{
    /**
     * @param string    $name  Tensor name as written in the header, e.g. "encoder.layer.0.attention.self.query.weight".
     * @param DType     $dtype Element type.
     * @param list<int> $shape Dimensions, outermost first (row-major / C order). [] is a scalar.
     * @param int       $begin Offset of the first byte, relative to the data section.
     * @param int       $end   Offset one past the last byte, relative to the data section.
     */
    public function __construct(
        public string $name,
        public DType $dtype,
        public array $shape,
        public int $begin,
        public int $end,
    ) {
    }

    /**
     * Number of elements: the product of all dimensions (1 for a scalar, 0 if any dimension is 0).
     *
     * @return int Number of elements.
     */
    public function elementCount(): int
    {
        return (int) array_product($this->shape);
    }

    /**
     * Number of bytes the tensor occupies in the file.
     *
     * @return int Size in bytes.
     */
    public function byteLength(): int
    {
        return $this->end - $this->begin;
    }
}
