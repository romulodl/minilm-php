<?php

declare(strict_types=1);

namespace MinilmPhp\Model\Safetensors;

use InvalidArgumentException;

/**
 * Decodes raw little-endian float bytes (F64 / F32 / F16 / BF16) into PHP
 * floats, and re-encodes them as little-endian F32.
 *
 * PHP's pack()/unpack() support F32 ("g") and F64 ("e") natively but have no
 * half-precision formats, so F16 and BF16 are handled with bit manipulation.
 *
 * Note: PHP floats are always 64-bit doubles, so decoding never loses precision.
 */
final class FloatCodec
{
    /** Number of values passed to a single pack() call; avoids huge spread-argument lists. */
    private const PACK_CHUNK = 65536;

    /**
     * Decode raw bytes into a zero-indexed list of floats.
     *
     * @param DType  $dtype Element type of $bytes; must be a float type.
     * @param string $bytes Raw little-endian data; length must be a multiple of the element size.
     *
     * @return list<float> Decoded values, zero-indexed.
     *
     * @throws InvalidArgumentException For integer or boolean dtypes.
     */
    public static function decode(DType $dtype, string $bytes): array
    {
        if ($bytes === '') {
            return [];
        }

        // unpack() returns keys starting at 1; array_values() re-indexes from 0.
        return match ($dtype) {
            DType::F32 => array_values(unpack('g*', $bytes)),
            DType::F64 => array_values(unpack('e*', $bytes)),
            DType::BF16 => array_values(unpack('g*', self::bf16ToF32Bytes($bytes))),
            DType::F16 => self::decodeF16($bytes),
            default => throw new InvalidArgumentException("Cannot decode non-float dtype {$dtype->value}"),
        };
    }

    /**
     * Re-encode raw bytes of any float dtype as little-endian F32 bytes.
     *
     * F32 input is returned untouched and BF16 widens losslessly. F16 also
     * widens losslessly. F64 is rounded to the nearest F32.
     *
     * @param DType  $dtype Element type of $bytes; must be a float type.
     * @param string $bytes Raw little-endian data.
     *
     * @return string Little-endian F32 bytes, 4 per value.
     *
     * @throws InvalidArgumentException For integer or boolean dtypes.
     */
    public static function toF32Bytes(DType $dtype, string $bytes): string
    {
        return match ($dtype) {
            DType::F32 => $bytes,
            DType::BF16 => self::bf16ToF32Bytes($bytes),
            DType::F64, DType::F16 => self::encodeF32(self::decode($dtype, $bytes)),
            default => throw new InvalidArgumentException("Cannot convert non-float dtype {$dtype->value}"),
        };
    }

    /**
     * Encode floats as little-endian F32 bytes.
     *
     * @param list<float> $values Values to encode; each is rounded to the nearest F32.
     *
     * @return string Little-endian F32 bytes, 4 per value.
     */
    public static function encodeF32(array $values): string
    {
        $out = '';
        // pack('g*', ...$values) with millions of spread arguments is slow and
        // memory hungry, so encode in fixed-size chunks.
        foreach (array_chunk($values, self::PACK_CHUNK) as $chunk) {
            $out .= pack('g*', ...$chunk);
        }

        return $out;
    }

    /**
     * Widen BF16 to F32 bytes.
     *
     * A BF16 value is exactly the upper 16 bits of an F32, so in little-endian
     * order each F32 is two zero bytes (the dropped low mantissa bits) followed
     * by the two BF16 bytes.
     *
     * @param string $bytes Raw BF16 data, 2 bytes per value, little-endian.
     *
     * @return string Little-endian F32 bytes, 4 per value.
     */
    private static function bf16ToF32Bytes(string $bytes): string
    {
        $out = '';
        $len = strlen($bytes);
        for ($i = 0; $i < $len; $i += 2) {
            $out .= "\0\0" . $bytes[$i] . $bytes[$i + 1];
        }

        return $out;
    }

    /**
     * Decode IEEE-754 half-precision values.
     *
     * Bit layout: [15] sign, [14..10] exponent (bias 15), [9..0] mantissa.
     *
     * @param string $bytes Raw F16 data, 2 bytes per value, little-endian.
     *
     * @return list<float> Decoded values, zero-indexed.
     */
    private static function decodeF16(string $bytes): array
    {
        $out = [];
        foreach (unpack('v*', $bytes) as $h) { // 'v' = unsigned 16-bit little-endian
            $sign = ($h & 0x8000) ? -1.0 : 1.0;
            $exp = ($h >> 10) & 0x1F;
            $mant = $h & 0x3FF;

            if ($exp === 0) {
                // Zero or subnormal: no implicit leading 1, fixed exponent 2^-14,
                // i.e. value = mant / 1024 * 2^-14 = mant * 2^-24.
                $out[] = $sign * $mant * 2 ** -24;
            } elseif ($exp === 31) {
                // All-ones exponent: infinity when the mantissa is 0, otherwise NaN.
                $out[] = $mant === 0 ? $sign * INF : NAN;
            } else {
                // Normal number: implicit leading 1.
                $out[] = $sign * (1 + $mant / 1024) * 2 ** ($exp - 15);
            }
        }

        return $out;
    }
}
