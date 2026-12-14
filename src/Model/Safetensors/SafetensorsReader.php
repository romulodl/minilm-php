<?php

declare(strict_types=1);

namespace MinilmPhp\Model\Safetensors;

use Generator;
use InvalidArgumentException;
use RuntimeException;

/**
 * Random-access reader for the safetensors format.
 *
 * File layout:
 *
 *   ┌──────────────────┬─────────────────────────┬──────────────────────────┐
 *   │ u64 LE: N        │ N bytes: JSON header    │ raw tensor data          │
 *   └──────────────────┴─────────────────────────┴──────────────────────────┘
 *
 * The header maps each tensor name to
 *   {"dtype": "F32", "shape": [384, 384], "data_offsets": [begin, end]}
 * with offsets relative to the start of the data section. An optional
 * "__metadata__" entry holds free-form string key/value pairs.
 *
 * Only the header is read on open(); tensor bytes are read on demand, so
 * listing or inspecting a large file is cheap.
 *
 * Example:
 *
 *   $reader = SafetensorsReader::open('model.safetensors');
 *   foreach ($reader->tensors() as $name => $info) {
 *       echo $name, ' ', implode('x', $info->shape), "\n";
 *   }
 *   $bias = $reader->readFloats('encoder.layer.0.output.dense.bias'); // list<float>
 *
 * @see https://github.com/huggingface/safetensors
 */
final class SafetensorsReader
{
    /** Guard against corrupt files claiming an absurd header size. */
    private const MAX_HEADER_BYTES = 100 * 1024 * 1024;

    /** @var resource Open read-only handle to the file. */
    private $handle;

    /**
     * Use open() to construct.
     *
     * @param resource                  $handle    Open file handle (ownership is transferred).
     * @param int                       $dataStart Absolute file offset of the data section (8 + header size).
     * @param array<string, TensorInfo> $tensors   Parsed header entries, in file order.
     * @param array<string, string>     $metadata  Contents of "__metadata__", if any.
     */
    private function __construct(
        $handle,
        private readonly int $dataStart,
        private readonly array $tensors,
        private readonly array $metadata,
    ) {
        $this->handle = $handle;
    }

    /**
     * Open a safetensors file and parse and validate its header.
     *
     * Validation checks that every tensor has a known dtype, a well-formed
     * shape, offsets inside the file, and a byte length matching its shape.
     *
     * @param string $path Path to a .safetensors file.
     *
     * @return self Reader with the header parsed; tensor data is read on demand.
     *
     * @throws InvalidArgumentException If the file does not exist.
     * @throws RuntimeException         If the file cannot be read or is not valid safetensors.
     */
    public static function open(string $path): self
    {
        if (!is_file($path)) {
            throw new InvalidArgumentException("Safetensors file not found: {$path}");
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Cannot open {$path}");
        }

        try {
            $fileSize = filesize($path);

            // 1. Header length: unsigned 64-bit little-endian integer.
            $prefix = fread($handle, 8);
            if ($prefix === false || strlen($prefix) !== 8) {
                throw new RuntimeException('File too short for a safetensors header');
            }
            $headerSize = unpack('P', $prefix)[1]; // 'P' = u64 little-endian
            if ($headerSize <= 0 || $headerSize > self::MAX_HEADER_BYTES || 8 + $headerSize > $fileSize) {
                throw new RuntimeException("Invalid safetensors header size: {$headerSize}");
            }

            // 2. JSON header (may be right-padded with spaces, which json_decode accepts).
            $json = self::readExactly($handle, $headerSize);
            $header = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($header)) {
                throw new RuntimeException('Safetensors header is not a JSON object');
            }

            // 3. Tensor entries; everything except "__metadata__" describes a tensor.
            $dataStart = 8 + $headerSize;
            $dataSize = $fileSize - $dataStart;
            $metadata = $header['__metadata__'] ?? [];
            unset($header['__metadata__']);

            $tensors = [];
            foreach ($header as $name => $entry) {
                $tensors[$name] = self::parseEntry((string) $name, $entry, $dataSize);
            }
        } catch (\Throwable $e) {
            fclose($handle);
            // Normalise JSON and other low-level errors into a RuntimeException.
            throw $e instanceof RuntimeException || $e instanceof InvalidArgumentException
                ? $e
                : new RuntimeException("Invalid safetensors file {$path}: {$e->getMessage()}", 0, $e);
        }

        return new self($handle, $dataStart, $tensors, $metadata);
    }

    /**
     * Release the file handle when the reader goes out of scope.
     */
    public function __destruct()
    {
        $this->close();
    }

    /**
     * Close the underlying file. Safe to call more than once; the reader is unusable afterwards.
     */
    public function close(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /**
     * All tensors, keyed by name, in the order they appear in the header.
     *
     * @return array<string, TensorInfo> Tensor name => header information.
     */
    public function tensors(): array
    {
        return $this->tensors;
    }

    /**
     * Free-form metadata from the "__metadata__" header entry (e.g. ["format" => "pt"]).
     *
     * @return array<string, string> Metadata key => value; [] if absent.
     */
    public function metadata(): array
    {
        return $this->metadata;
    }

    /**
     * Whether a tensor with this exact name exists.
     *
     * @param string $name Tensor name as written in the header.
     *
     * @return bool True if the tensor is in the header.
     */
    public function has(string $name): bool
    {
        return isset($this->tensors[$name]);
    }

    /**
     * Header information for one tensor.
     *
     * @param string $name Tensor name as written in the header.
     *
     * @return TensorInfo The tensor's dtype, shape and offsets.
     *
     * @throws InvalidArgumentException If the tensor does not exist.
     */
    public function info(string $name): TensorInfo
    {
        return $this->tensors[$name]
            ?? throw new InvalidArgumentException("Tensor not found: {$name}");
    }

    /**
     * A tensor's raw bytes, exactly as stored (little-endian, row-major).
     *
     * Loads the whole tensor into one string; use streamRaw() for large tensors
     * when memory matters.
     *
     * @param string $name Tensor name as written in the header.
     *
     * @return string The tensor's bytes; empty for a zero-element tensor.
     *
     * @throws InvalidArgumentException If the tensor does not exist.
     * @throws RuntimeException         On I/O errors.
     */
    public function readRaw(string $name): string
    {
        $info = $this->info($name);
        if ($info->byteLength() === 0) {
            return '';
        }
        $this->seek($info->begin);

        return self::readExactly($this->handle, $info->byteLength());
    }

    /**
     * Stream a tensor's raw bytes in chunks.
     *
     * Chunk sizes are rounded down to a multiple of the element size (minimum
     * one element), so every chunk can be decoded on its own.
     *
     * @param string $name       Tensor name.
     * @param int    $chunkBytes Target chunk size in bytes (default 4 MiB).
     *
     * @return Generator<int, string> Chunks of raw bytes, in order.
     *
     * @throws InvalidArgumentException If the tensor does not exist.
     * @throws RuntimeException         On I/O errors.
     */
    public function streamRaw(string $name, int $chunkBytes = 4 * 1024 * 1024): Generator
    {
        $info = $this->info($name);
        $elem = $info->dtype->byteSize();
        $chunkBytes = max($elem, intdiv($chunkBytes, $elem) * $elem);

        $remaining = $info->byteLength();
        $position = $info->begin;
        while ($remaining > 0) {
            // Seek before every chunk: between yields the caller may have used
            // this reader to read something else, moving the file pointer.
            $this->seek($position);
            $size = min($chunkBytes, $remaining);
            yield self::readExactly($this->handle, $size);
            $position += $size;
            $remaining -= $size;
        }
    }

    /**
     * Decode a float tensor into a flat, zero-indexed, row-major list.
     *
     * For a [rows, cols] matrix, element (r, c) is at index r * cols + c.
     *
     * @param string $name Tensor name as written in the header.
     *
     * @return list<float> All elements, row-major.
     *
     * @throws InvalidArgumentException If the tensor does not exist or is not a float type.
     * @throws RuntimeException         On I/O errors.
     */
    public function readFloats(string $name): array
    {
        $info = $this->info($name);
        if (!$info->dtype->isFloat()) {
            throw new InvalidArgumentException("Tensor {$name} has non-float dtype {$info->dtype->value}");
        }

        return FloatCodec::decode($info->dtype, $this->readRaw($name));
    }

    /**
     * Move the file pointer to an offset relative to the data section.
     *
     * @param int $offset Byte offset from the start of the data section.
     *
     * @throws RuntimeException If the seek fails.
     */
    private function seek(int $offset): void
    {
        if (fseek($this->handle, $this->dataStart + $offset) !== 0) {
            throw new RuntimeException('Seek failed in safetensors file');
        }
    }

    /**
     * Validate one header entry and build its TensorInfo.
     *
     * @param string $name     Tensor name (header key).
     * @param mixed  $entry    Decoded JSON value for the key.
     * @param int    $dataSize Size of the data section in bytes, used for bounds checks.
     *
     * @return TensorInfo Validated tensor description.
     *
     * @throws RuntimeException If the entry is malformed or inconsistent.
     */
    private static function parseEntry(string $name, mixed $entry, int $dataSize): TensorInfo
    {
        if (!is_array($entry) || !isset($entry['dtype'], $entry['shape'], $entry['data_offsets'])) {
            throw new RuntimeException("Malformed header entry for tensor {$name}");
        }
        $dtype = DType::tryFrom((string) $entry['dtype'])
            ?? throw new RuntimeException("Unsupported dtype {$entry['dtype']} for tensor {$name}");

        // Shape must be a JSON array of non-negative integers.
        $shape = $entry['shape'];
        $offsets = $entry['data_offsets'];
        if (!is_array($shape) || !array_is_list($shape) || !is_array($offsets) || count($offsets) !== 2) {
            throw new RuntimeException("Malformed shape/offsets for tensor {$name}");
        }
        foreach ($shape as $dim) {
            if (!is_int($dim) || $dim < 0) {
                throw new RuntimeException("Invalid shape for tensor {$name}");
            }
        }

        // Offsets must be ordered and lie inside the data section.
        [$begin, $end] = $offsets;
        if (!is_int($begin) || !is_int($end) || $begin < 0 || $end < $begin || $end > $dataSize) {
            throw new RuntimeException("Data offsets out of range for tensor {$name}");
        }

        // The byte span must match the shape exactly, otherwise decoding would misalign.
        $info = new TensorInfo($name, $dtype, $shape, $begin, $end);
        $expected = $info->elementCount() * $dtype->byteSize();
        if ($expected !== $info->byteLength()) {
            throw new RuntimeException(
                "Tensor {$name}: shape implies {$expected} bytes but offsets span {$info->byteLength()}"
            );
        }

        return $info;
    }

    /**
     * Read exactly $length bytes from the current position.
     *
     * fread() may return fewer bytes than asked for (e.g. on network streams),
     * so loop until the buffer is full.
     *
     * @param resource $handle Open file handle, positioned at the first byte to read.
     * @param int      $length Number of bytes to read.
     *
     * @return string Exactly $length bytes.
     *
     * @throws RuntimeException If end of file is reached first.
     */
    private static function readExactly($handle, int $length): string
    {
        $buffer = '';
        while (strlen($buffer) < $length) {
            $chunk = fread($handle, $length - strlen($buffer));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Unexpected end of safetensors file');
            }
            $buffer .= $chunk;
        }

        return $buffer;
    }
}
