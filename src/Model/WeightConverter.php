<?php

declare(strict_types=1);

namespace MinilmPhp\Model;

use InvalidArgumentException;
use MinilmPhp\Model\Safetensors\FloatCodec;
use MinilmPhp\Model\Safetensors\SafetensorsReader;
use RuntimeException;

/**
 * Converts a Hugging Face all-MiniLM-L6-v2 checkout into the package's PHP-friendly layout.
 *
 * Input directory (as downloaded by tools/download-model.php):
 *   model.safetensors, config.json, vocab.txt   required
 *   tokenizer*.json, sentence_bert_config.json, modules.json, 1_Pooling/config.json   optional
 *
 * Output directory:
 *   weights.bin    every encoder tensor as contiguous little-endian F32, row-major,
 *                  in ModelConfig::expectedTensors() order
 *   weights.php    index returning ['tensors' => [name => [shape, offset, length]], ...];
 *                  plain PHP so OPcache can keep it in shared memory
 *   *.json, vocab.txt   copied as-is (1_Pooling/config.json becomes pooling_config.json)
 *
 * Along the way the converter:
 *   - validates every tensor's presence, dtype and shape against config.json,
 *   - widens F16/BF16/F64 to F32,
 *   - drops tensors the encoder does not use (pooler.*, embeddings.position_ids),
 *   - strips a "bert." name prefix if the checkpoint has one.
 *
 * Output files are written to *.tmp and renamed at the end, so an interrupted
 * run never leaves a half-written weights.bin next to a valid index.
 *
 * Needs well under 64 MB of memory: tensors are streamed in 4 MiB chunks.
 */
final class WeightConverter
{
    /** Bump when the weights.php / weights.bin layout changes; ModelLoader checks it. */
    public const FORMAT_VERSION = 1;

    /** Source file => target file name. Copied only if present (see REQUIRED_FILES). */
    private const COPY_FILES = [
        'config.json' => 'config.json',
        'vocab.txt' => 'vocab.txt',
        'tokenizer.json' => 'tokenizer.json',
        'tokenizer_config.json' => 'tokenizer_config.json',
        'special_tokens_map.json' => 'special_tokens_map.json',
        'sentence_bert_config.json' => 'sentence_bert_config.json',
        'modules.json' => 'modules.json',
        '1_Pooling/config.json' => 'pooling_config.json',
    ];

    /** Files that must exist in the source directory. */
    private const REQUIRED_FILES = ['config.json', 'vocab.txt', 'model.safetensors'];

    /** @var callable(string): void Progress logger; receives one line per call. */
    private $log;

    /**
     * @param (callable(string): void)|null $log Optional progress logger, e.g. fn ($l) => print("$l\n").
     */
    public function __construct(?callable $log = null)
    {
        $this->log = $log ?? static function (string $message): void {
        };
    }

    /**
     * Convert $sourceDir into $targetDir, creating the target if needed and
     * overwriting a previous conversion.
     *
     * @param string $sourceDir Directory holding model.safetensors, config.json and vocab.txt.
     * @param string $targetDir Directory to write weights.bin, weights.php and the copied files to.
     *
     * @return array<string, mixed> The manifest written to weights.php.
     *
     * @throws InvalidArgumentException If a required source file is missing.
     * @throws RuntimeException         If the weights do not match config.json, or on I/O errors.
     */
    public function convert(string $sourceDir, string $targetDir): array
    {
        $sourceDir = rtrim($sourceDir, '/');
        $targetDir = rtrim($targetDir, '/');

        foreach (self::REQUIRED_FILES as $file) {
            if (!is_file("{$sourceDir}/{$file}")) {
                throw new InvalidArgumentException("Missing required source file: {$sourceDir}/{$file}");
            }
        }
        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            throw new RuntimeException("Cannot create {$targetDir}");
        }

        // Validate everything up front so nothing is written for a bad checkpoint.
        $config = ModelConfig::fromDirectory($sourceDir);
        $safetensorsPath = "{$sourceDir}/model.safetensors";
        $reader = SafetensorsReader::open($safetensorsPath);

        $sourceNames = $this->mapSourceNames(array_keys($reader->tensors()));
        $expected = $config->expectedTensors();
        $this->validate($reader, $sourceNames, $expected);

        $binTmp = "{$targetDir}/weights.bin.tmp";
        $out = fopen($binTmp, 'wb');
        if ($out === false) {
            throw new RuntimeException("Cannot write {$binTmp}");
        }

        // Stream each tensor into weights.bin, recording where it lands.
        $index = [];
        $offset = 0;
        try {
            foreach ($expected as $name => $shape) {
                $sourceName = $sourceNames[$name];
                $dtype = $reader->info($sourceName)->dtype;
                $length = 0;
                foreach ($reader->streamRaw($sourceName) as $chunk) {
                    $bytes = FloatCodec::toF32Bytes($dtype, $chunk);
                    if (fwrite($out, $bytes) !== strlen($bytes)) {
                        throw new RuntimeException('Short write to weights.bin');
                    }
                    $length += strlen($bytes);
                }
                $index[$name] = ['shape' => $shape, 'offset' => $offset, 'length' => $length];
                $offset += $length;
                ($this->log)(sprintf('  %-55s %-12s %s', $name, '[' . implode(', ', $shape) . ']', $dtype->value));
            }
        } finally {
            fclose($out);
            $reader->close();
        }

        // The checksums let ModelLoader detect corruption and tie the output to its source.
        $manifest = [
            'format' => self::FORMAT_VERSION,
            'dtype' => 'F32',
            'byte_order' => 'little-endian',
            'total_bytes' => $offset,
            'source_sha256' => hash_file('sha256', $safetensorsPath),
            'weights_sha256' => hash_file('sha256', $binTmp),
            'tensors' => $index,
        ];

        $phpTmp = "{$targetDir}/weights.php.tmp";
        $php = "<?php\n\n// Generated by MinilmPhp\\Model\\WeightConverter. Do not edit.\n\nreturn "
            . var_export($manifest, true) . ";\n";
        if (file_put_contents($phpTmp, $php) === false) {
            throw new RuntimeException("Cannot write {$phpTmp}");
        }

        // Publish: weights.bin first, then the index that refers to it.
        rename($binTmp, "{$targetDir}/weights.bin");
        rename($phpTmp, "{$targetDir}/weights.php");

        foreach (self::COPY_FILES as $from => $to) {
            if (is_file("{$sourceDir}/{$from}") && !copy("{$sourceDir}/{$from}", "{$targetDir}/{$to}")) {
                throw new RuntimeException("Cannot copy {$from}");
            }
        }

        ($this->log)(sprintf('Wrote %d tensors, %.1f MB', count($index), $offset / 1048576));

        return $manifest;
    }

    /**
     * Map canonical tensor names to the names used in the source file.
     *
     * Checkpoints saved from BertForXxx models prefix every name with "bert.";
     * sentence-transformers saves a bare BertModel without it. Both are accepted.
     *
     * @param list<string> $names Names as they appear in the safetensors header.
     *
     * @return array<string, string> Canonical name => source name.
     */
    private function mapSourceNames(array $names): array
    {
        $map = [];
        foreach ($names as $name) {
            $canonical = str_starts_with($name, 'bert.') ? substr($name, 5) : $name;
            $map[$canonical] = $name;
        }

        return $map;
    }

    /**
     * Check that every expected tensor exists, is a float type and has the expected shape.
     *
     * All problems are collected and reported together.
     *
     * @param SafetensorsReader         $reader      Open reader for the source checkpoint.
     * @param array<string, string>    $sourceNames Canonical name => source name.
     * @param array<string, list<int>> $expected    Canonical name => expected shape.
     *
     * @throws RuntimeException Listing every mismatch.
     */
    private function validate(SafetensorsReader $reader, array $sourceNames, array $expected): void
    {
        $errors = [];
        foreach ($expected as $name => $shape) {
            if (!isset($sourceNames[$name])) {
                $errors[] = "missing tensor {$name}";
                continue;
            }
            $info = $reader->info($sourceNames[$name]);
            if (!$info->dtype->isFloat()) {
                $errors[] = "{$name}: non-float dtype {$info->dtype->value}";
            }
            if ($info->shape !== $shape) {
                $errors[] = sprintf(
                    '%s: expected shape [%s], found [%s]',
                    $name,
                    implode(', ', $shape),
                    implode(', ', $info->shape),
                );
            }
        }
        if ($errors !== []) {
            throw new RuntimeException("Weights do not match config.json:\n  - " . implode("\n  - ", $errors));
        }
    }
}
