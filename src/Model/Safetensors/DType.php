<?php

declare(strict_types=1);

namespace MinilmPhp\Model\Safetensors;

/**
 * Element types defined by the safetensors specification.
 *
 * The enum value is the exact string used in the "dtype" field of a
 * safetensors header, so DType::tryFrom($entry['dtype']) parses it directly.
 * All multi-byte types are stored little-endian.
 *
 * @see https://github.com/huggingface/safetensors#format
 */
enum DType: string
{
    /** IEEE-754 double precision (8 bytes). */
    case F64 = 'F64';

    /** IEEE-754 single precision (4 bytes); the dtype of all-MiniLM-L6-v2. */
    case F32 = 'F32';

    /** IEEE-754 half precision (2 bytes): 1 sign, 5 exponent, 10 mantissa bits. */
    case F16 = 'F16';

    /** bfloat16 (2 bytes): the upper half of an F32 (1 sign, 8 exponent, 7 mantissa bits). */
    case BF16 = 'BF16';

    /** Signed 64-bit integer, e.g. BERT's "position_ids" buffer. */
    case I64 = 'I64';

    /** Signed 32-bit integer. */
    case I32 = 'I32';

    /** Signed 16-bit integer. */
    case I16 = 'I16';

    /** Signed 8-bit integer (quantised weights). */
    case I8 = 'I8';

    /** Unsigned 8-bit integer. */
    case U8 = 'U8';

    /** Boolean, one byte per element. */
    case BOOL = 'BOOL';

    /**
     * Size of one element in bytes.
     *
     * Used to validate that a tensor's data_offsets span exactly
     * product(shape) * byteSize() bytes.
     *
     * @return int Bytes per element: 1, 2, 4 or 8.
     */
    public function byteSize(): int
    {
        return match ($this) {
            self::F64, self::I64 => 8,
            self::F32, self::I32 => 4,
            self::F16, self::BF16, self::I16 => 2,
            self::I8, self::U8, self::BOOL => 1,
        };
    }

    /**
     * Whether this is a floating-point type that FloatCodec can decode.
     *
     * @return bool True for F64, F32, F16 and BF16.
     */
    public function isFloat(): bool
    {
        return match ($this) {
            self::F64, self::F32, self::F16, self::BF16 => true,
            default => false,
        };
    }
}
