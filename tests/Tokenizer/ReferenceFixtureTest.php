<?php

declare(strict_types=1);

namespace MinilmPhp\Tests\Tokenizer;

use MinilmPhp\Tokenizer\Tokenizer;
use MinilmPhp\Tests\TestCase;

/**
 * Compares the PHP tokenizer with Hugging Face's own tokenizer, case by case.
 *
 * The fixture tests/fixtures/tokenizer-reference.json is generated once, at
 * development time, by tools/generate-tokenizer-fixtures.py. The test is
 * skipped if the fixture or the model is missing.
 */
final class ReferenceFixtureTest extends TestCase
{
    private const MODEL_DIR = __DIR__ . '/../../models/all-minilm-l6-v2';
    private const FIXTURE = __DIR__ . '/../fixtures/tokenizer-reference.json';

    public function testMatchesHuggingFaceTokenizer(): void
    {
        if (!is_file(self::FIXTURE)) {
            $this->skip('no reference fixture (python3 tools/generate-tokenizer-fixtures.py)');
        }
        if (!is_file(self::MODEL_DIR . '/vocab.txt')) {
            $this->skip('model not converted');
        }

        $tokenizer = Tokenizer::fromDirectory(self::MODEL_DIR);
        $cases = json_decode((string) file_get_contents(self::FIXTURE), true, 512, JSON_THROW_ON_ERROR);

        $mismatches = [];
        foreach ($cases as $case) {
            $actual = $tokenizer->encode($case['text']);
            if ($actual->ids !== $case['ids']) {
                $mismatches[] = sprintf(
                    "%s\n    expected: %s\n    actual:   %s",
                    json_encode(mb_strimwidth($case['text'], 0, 60, '…'), JSON_UNESCAPED_UNICODE),
                    implode(' ', $case['tokens']),
                    implode(' ', $actual->tokens),
                );
            }
            $this->assertions++;
        }
        $this->assertSame([], $mismatches, count($mismatches) . ' of ' . count($cases) . " cases differ:\n" . implode("\n", $mismatches));
    }
}
