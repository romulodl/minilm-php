<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Model;

/**
 * Builds small safetensors files for tests.
 */
final class SafetensorsFixture
{
    /**
     * @param array<string, array{dtype: string, shape: list<int>, data: string}> $tensors raw byte data
     * @param array<string, string> $metadata
     */
    public static function write(string $path, array $tensors, array $metadata = []): void
    {
        $header = [];
        if ($metadata !== []) {
            $header['__metadata__'] = $metadata;
        }
        $body = '';
        foreach ($tensors as $name => $t) {
            $begin = strlen($body);
            $body .= $t['data'];
            $header[$name] = [
                'dtype' => $t['dtype'],
                'shape' => $t['shape'],
                'data_offsets' => [$begin, strlen($body)],
            ];
        }
        $json = json_encode($header, JSON_THROW_ON_ERROR);
        // The spec pads the header with spaces to an 8-byte boundary.
        $json .= str_repeat(' ', (8 - strlen($json) % 8) % 8);

        file_put_contents($path, pack('P', strlen($json)) . $json . $body);
    }

    /**
     * @param list<float> $values
     */
    public static function f32(array $values): string
    {
        return $values === [] ? '' : pack('g*', ...$values);
    }

    /**
     * Encode floats as F16 (only exactly representable values are supported in tests).
     *
     * @param list<float> $values
     */
    public static function f16(array $values): string
    {
        $out = '';
        foreach ($values as $v) {
            if ($v == 0.0) {
                $out .= pack('v', 0);
                continue;
            }
            $sign = $v < 0 ? 0x8000 : 0;
            $v = abs($v);
            $exp = (int) floor(log($v, 2));
            $mant = (int) round(($v / 2 ** $exp - 1) * 1024);
            $out .= pack('v', $sign | (($exp + 15) << 10) | $mant);
        }

        return $out;
    }

    /**
     * BF16: the upper 16 bits of the F32 encoding.
     *
     * @param list<float> $values
     */
    public static function bf16(array $values): string
    {
        $out = '';
        foreach ($values as $v) {
            $out .= substr(pack('g', $v), 2, 2);
        }

        return $out;
    }

    /**
     * @param list<int> $values
     */
    public static function i64(array $values): string
    {
        return pack('P*', ...$values);
    }
}
