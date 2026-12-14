<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Model;

use InvalidArgumentException;
use MinilmPhp\Model\Safetensors\DType;
use MinilmPhp\Model\Safetensors\FloatCodec;
use MinilmPhp\Model\Safetensors\SafetensorsReader;
use MinilmPhp\Tests\TestCase;
use RuntimeException;

final class SafetensorsReaderTest extends TestCase
{
    private string $path;

    public function setUp(): void
    {
        $this->path = $this->tempDir() . '/model.safetensors';
        SafetensorsFixture::write($this->path, [
            'a.weight' => ['dtype' => 'F32', 'shape' => [2, 3], 'data' => SafetensorsFixture::f32([1.5, -2.0, 0.25, 3.0, 4.0, -0.125])],
            'half' => ['dtype' => 'F16', 'shape' => [4], 'data' => SafetensorsFixture::f16([1.0, -2.0, 0.5, 1024.0])],
            'brain' => ['dtype' => 'BF16', 'shape' => [3], 'data' => SafetensorsFixture::bf16([1.0, -3.0, 0.15625])],
            'ids' => ['dtype' => 'I64', 'shape' => [1, 3], 'data' => SafetensorsFixture::i64([0, 1, 2])],
            'empty' => ['dtype' => 'F32', 'shape' => [0], 'data' => ''],
        ], ['format' => 'pt']);
    }

    public function testParsesHeader(): void
    {
        $reader = SafetensorsReader::open($this->path);

        $this->assertSame(['a.weight', 'half', 'brain', 'ids', 'empty'], array_keys($reader->tensors()));
        $this->assertSame(['format' => 'pt'], $reader->metadata());

        $info = $reader->info('a.weight');
        $this->assertSame(DType::F32, $info->dtype);
        $this->assertSame([2, 3], $info->shape);
        $this->assertSame(6, $info->elementCount());
        $this->assertSame(24, $info->byteLength());
        $this->assertTrue($reader->has('ids'));
        $this->assertTrue(!$reader->has('missing'));
    }

    public function testReadsFloatsOfEveryFloatDtype(): void
    {
        $reader = SafetensorsReader::open($this->path);

        $this->assertFloatsEqual([1.5, -2.0, 0.25, 3.0, 4.0, -0.125], $reader->readFloats('a.weight'));
        $this->assertFloatsEqual([1.0, -2.0, 0.5, 1024.0], $reader->readFloats('half'));
        $this->assertFloatsEqual([1.0, -3.0, 0.15625], $reader->readFloats('brain'));
        $this->assertSame([], $reader->readFloats('empty'));
    }

    public function testReadsRawAndStreamsInElementAlignedChunks(): void
    {
        $reader = SafetensorsReader::open($this->path);

        $this->assertSame(SafetensorsFixture::i64([0, 1, 2]), $reader->readRaw('ids'));

        $chunks = iterator_to_array($reader->streamRaw('a.weight', 10), false);
        $this->assertSame([8, 8, 8], array_map('strlen', $chunks)); // 10 rounded down to 2 floats
        $this->assertSame($reader->readRaw('a.weight'), implode('', $chunks));
    }

    public function testRejectsNonFloatDecode(): void
    {
        $reader = SafetensorsReader::open($this->path);
        $this->assertThrows(InvalidArgumentException::class, fn () => $reader->readFloats('ids'), 'non-float');
        $this->assertThrows(InvalidArgumentException::class, fn () => $reader->info('nope'), 'not found');
    }

    public function testRejectsCorruptFiles(): void
    {
        $dir = $this->tempDir();

        file_put_contents("{$dir}/short", "\x01\x02");
        $this->assertThrows(RuntimeException::class, fn () => SafetensorsReader::open("{$dir}/short"));

        file_put_contents("{$dir}/huge", pack('P', 1 << 40) . '{}');
        $this->assertThrows(RuntimeException::class, fn () => SafetensorsReader::open("{$dir}/huge"), 'header size');

        file_put_contents("{$dir}/json", pack('P', 4) . 'nope');
        $this->assertThrows(RuntimeException::class, fn () => SafetensorsReader::open("{$dir}/json"));

        $bad = json_encode(['t' => ['dtype' => 'F32', 'shape' => [3], 'data_offsets' => [0, 8]]]);
        file_put_contents("{$dir}/size", pack('P', strlen($bad)) . $bad . str_repeat("\0", 8));
        $this->assertThrows(RuntimeException::class, fn () => SafetensorsReader::open("{$dir}/size"), 'shape implies');

        $oob = json_encode(['t' => ['dtype' => 'F32', 'shape' => [4], 'data_offsets' => [0, 16]]]);
        file_put_contents("{$dir}/oob", pack('P', strlen($oob)) . $oob . str_repeat("\0", 8));
        $this->assertThrows(RuntimeException::class, fn () => SafetensorsReader::open("{$dir}/oob"), 'out of range');

        $dtype = json_encode(['t' => ['dtype' => 'C64', 'shape' => [1], 'data_offsets' => [0, 8]]]);
        file_put_contents("{$dir}/dtype", pack('P', strlen($dtype)) . $dtype . str_repeat("\0", 8));
        $this->assertThrows(RuntimeException::class, fn () => SafetensorsReader::open("{$dir}/dtype"), 'Unsupported dtype');

        $this->assertThrows(InvalidArgumentException::class, fn () => SafetensorsReader::open("{$dir}/missing"));
    }

    public function testF16SpecialValues(): void
    {
        $values = FloatCodec::decode(DType::F16, pack('v*', 0x3C00, 0xC000, 0x7BFF, 0x0001, 0x7C00, 0xFC00, 0x8000));
        $this->assertFloatsEqual([1.0, -2.0, 65504.0, 2 ** -24], array_slice($values, 0, 4));
        $this->assertSame(INF, $values[4]);
        $this->assertSame(-INF, $values[5]);
        $this->assertSame(0.0, abs($values[6]));
        $this->assertTrue(is_nan(FloatCodec::decode(DType::F16, pack('v', 0x7E00))[0]));
    }

    public function testToF32BytesRoundTrips(): void
    {
        $expected = [0.5, -1.25, 8.0];
        foreach ([
            [DType::F16, SafetensorsFixture::f16($expected)],
            [DType::BF16, SafetensorsFixture::bf16($expected)],
            [DType::F64, pack('e*', ...$expected)],
            [DType::F32, SafetensorsFixture::f32($expected)],
        ] as [$dtype, $bytes]) {
            $this->assertSame(SafetensorsFixture::f32($expected), FloatCodec::toF32Bytes($dtype, $bytes), $dtype->value);
        }
    }
}
