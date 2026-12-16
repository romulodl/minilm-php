# MiniLM-PHP

Sentence embeddings with [all-MiniLM-L6-v2](https://huggingface.co/sentence-transformers/all-MiniLM-L6-v2)
in **pure PHP**: no Python, no ONNX, no native extensions, no external API.

```php
$model = MiniLM::load(__DIR__ . '/models/all-minilm-l6-v2');
$vector = $model->embed('The weather is lovely today.');   // 384 floats
```

It produces the same embeddings as the original sentence-transformers model:
all 25 published reference similarities are reproduced to 4 decimals
([accuracy report](docs/Stage06.md)).

## Requirements

- PHP ≥ 8.2 with `ext-intl` and `ext-mbstring` (both standard)
- ~512 MB `memory_limit` (the loaded model uses ~310 MB)
- Recommended: OPcache JIT, which makes it **5–7× faster**

## Installation

```bash
composer require vinojcardoza/minilm-php
vendor/bin/minilm-download-model    # original files from Hugging Face (~91 MB)
vendor/bin/minilm-convert-weights   # → models/all-minilm-l6-v2/ (PHP weight format)
```

The model files are not part of the package. Both commands write to
`models/` under the current directory; pass paths to choose another place:

```bash
vendor/bin/minilm-download-model storage/minilm-source
vendor/bin/minilm-convert-weights storage/minilm-source storage/minilm
```

## Working on this repository

```bash
composer install
composer download-model      # original files from Hugging Face (~91 MB)
composer convert-weights     # → models/all-minilm-l6-v2/ (PHP weight format)
```

## Usage

```php
use MinilmPhp\Model\MiniLM;
use MinilmPhp\Tasks\Embeddings;
use MinilmPhp\Tasks\Similarity;

$model = MiniLM::load(__DIR__ . '/models/all-minilm-l6-v2');   // ~1 s: load once, reuse

// Embeddings (unit-length, 384 dimensions)
$embeddings = new Embeddings($model);                        // caches up to 1,000 texts
$v = $embeddings->embed('The weather is lovely today.');
$blob = Embeddings::toBinary($v);                            // 1,536 bytes for storage
$v = Embeddings::fromBinary($blob);

// Similarity and semantic search
$similarity = new Similarity($embeddings);
$similarity->compare('The weather is lovely today.', "It's so sunny outside!");   // 0.666
$similarity->rank('A man is eating pasta.', $documents, topK: 3);
// [['index' => …, 'text' => …, 'score' => 0.7035], …]
```

### Exact vector search

`Similarity::search($queryVector, $corpusVectors, topK: 10)` scores every vector by cosine similarity. It accepts unnormalized vectors and returns `index` and `score` in descending score order. Indices are zero-based positions, not array keys. Equal scores keep corpus order, including at the cutoff. Omit `topK` for the full ranking.

Search computes the query norm once. For positive K up to a quarter of the corpus, a heap retains only K candidates. Larger requests use a full sort. A NaN score triggers the full sort to preserve PHP's ordering behavior.

In the [Phase 4 measurements](docs/benchmarks/round9/phase4/README.md), top-10 search over 100,000 precomputed 384-dimensional vectors ran 2.03–2.04× faster. Median extra peak PHP memory fell from 47.1 MB to 146 KB. The corpus itself still used about 1.24 GB on this PHP build. These measurements exclude embedding generation, which can dominate `rank()` on uncached text.

### Embedding cache

Reuse the same `Embeddings` instance across calls. It holds up to 1,000 texts by default, including ranking queries. Set `cacheSize: 0` to disable caching. Single texts and batches with at most `cacheSize` distinct texts use least recently used eviction.

Larger batches read existing entries before admitting misses. They reuse duplicate results in input order without promoting every hit. Each scan admits the last distinct misses up to the larger of the free space and half the capacity, rounded up. This lets new documents enter without flushing a full cache in one scan, except at capacity one. Temporary indices grow with the number of distinct inputs and are released on return.

On the [Phase 3 corpus](docs/benchmarks/round9/phase3/README.md), each repeat of the same 2,000-document ranking reused 999 documents and the query. The other 1,001 documents still needed inference.

## Stream embeddings

Run from the directory containing `models/all-minilm-l6-v2`. In this checkout use `bin/minilm-embed` instead of `vendor/bin/minilm-embed`.

```bash
printf 'Hello!\n\nCafé\n' | XDEBUG_MODE=off php -d memory_limit=1G \
  -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M \
  vendor/bin/minilm-embed
```

The command requires at least 512M or unlimited memory. It loads once and writes one JSON array of 384 round-trip doubles per UTF-8 line, in order. LF and CRLF end records. A blank line embeds empty text. Empty stdin yields no records. The final newline is optional. Invalid input stops the command with a line number on stderr and a nonzero exit. Earlier records remain valid.

Use `--jsonl` for one JSON string per line, for example `"first\nsecond"`. Use `--binary` with either input mode for consecutive 1,536-byte `Embeddings::toBinary()` records, each containing 384 little-endian float32 values without a header or separator. Read exactly one record at a time with `Embeddings::fromBinary()`. Input stays line-framed text, never raw binary.

### Parallel bulk embedding

For large inputs, add `--workers N` (1 to 64). The default is one, with no warm-up or fork. Start with one for short requests. On the tested 10-core Apple M4 with Herd PHP 8.4.28 and tracing JIT, **10 workers** processed 1,000 texts in 7.31–7.35 seconds versus 30.87–30.92 seconds with one. Seven texts were faster with one. [Benchmark and memory limits](docs/benchmarks/round9/phase2/README.md).

```bash
XDEBUG_MODE=off php -d memory_limit=1G -d opcache.enable_cli=1 \
  -d opcache.jit=tracing -d opcache.jit_buffer_size=128M \
  vendor/bin/minilm-embed --workers 10 < documents.txt > vectors.jsonl
```

Parallel mode requires optional `pcntl`, `posix_kill` and Unix stream socket pairs. If these functions are unavailable, the command warns on stderr and runs one worker. A fork failure or a worker error stops the command with a nonzero exit. The parent loads and warms the model once. Workers inherit it, but open independent read handles for lazy lookups. Output stays ordered in all formats. At most 16 times the worker count in records can be outstanding. Individual input lines must fit in memory. The PHP memory limit applies per process, not to the group.

## Enabling JIT

```ini
; php.ini
opcache.enable=1
opcache.enable_cli=1
opcache.jit=tracing
opcache.jit_buffer_size=128M
memory_limit=512M
```

## Performance

One CPU core, PHP 8.4, full model:

| Input length | JIT on | JIT off |
|---|---|---|
| 5 tokens | 0.12 s | 0.77 s |
| 16 tokens | 0.37 s | 2.5 s |
| 64 tokens | 1.5 s | 10.7 s |
| 256 tokens (maximum) | 6.7 s | ~45 s |

Good for indexing, background jobs and moderate request volumes. For
high-throughput serving, a native runtime will be much faster.

## How it works

```mermaid
flowchart LR
    T["text"] --> TOK["WordPiece tokenizer"]
    TOK --> EMB["embeddings"]
    EMB --> L["6 × transformer layer<br/>(12-head attention, GELU FFN)"]
    L --> P["mean pooling"]
    P --> N["L2 normalise"]
    N --> V["384-dim vector"]
```

## Stages

The model was built in six stages, each with its own document.

### 1. Safetensors reader and PHP weight format ([docs/Stage01.md](docs/Stage01.md))

Reads Hugging Face's `model.safetensors` directly in PHP and converts the 101
encoder tensors into one compact float32 file (`weights.bin`, 86 MB). An index
(`weights.php`) records where each tensor starts. The converter checks every
tensor's shape against `config.json`, and the converted weights are
bit-identical to the original. The 30,522-row word-embedding table is never
loaded whole; only the rows for the current tokens are read.

### 2. WordPiece tokenizer ([docs/Stage02.md](docs/Stage02.md))

A PHP copy of the Hugging Face tokenizer this model uses. It cleans the text,
strips accents and lowercases it, splits words and punctuation, and breaks
words into vocabulary pieces (`unaffable` → `una ##ffa ##ble`). It then adds
`[CLS]`/`[SEP]` and truncates to 256 tokens. It handles Unicode edge cases
such as Greek sigma, zero-width characters and CJK text, and processes about
1.2 million tokens per second.

### 3. Tensor operations ([docs/Stage03.md](docs/Stage03.md))

The maths toolkit: matrix multiplication, softmax, LayerNorm, GELU and the
reshaping needed for attention heads. Every layout and loop style was
benchmarked. The chosen multiply kernel computes 8 outputs per pass and
reaches ~1 GFLOP/s with JIT. PHP has no `erf()`, so the exact GELU uses a
custom one, accurate to 3e-15.

### 4. Six transformer encoder layers ([docs/Stage04.md](docs/Stage04.md))

These operations assembled into the full BERT encoder: embeddings followed
by six layers of 12-head self-attention and a feed-forward block, each with a
residual connection and LayerNorm. The classes map one-to-one onto Hugging
Face's `BertModel`, support attention masks for padding, and can return the
output of every layer for debugging.

### 5. Mean pooling and the public API ([docs/Stage05.md](docs/Stage05.md))

Averages the token vectors into one sentence vector and scales it to unit
length, as sentence-transformers does. Then wraps everything in a small API:
`MiniLM` (text → vector), `Embeddings` (cache, 1,536-byte storage format) and
`Similarity` (compare, rank, semantic search).

### 6. Accuracy benchmarking ([docs/Stage06.md](docs/Stage06.md))

Compares the PHP output with the original Python model. All 25 published
reference similarities are reproduced to 4 decimals, with errors no larger
than the rounding of the published values. A per-dimension comparison against
reference vectors is ready, using a development-only script that needs Python.

## Development

```bash
composer test               # test suite (with JIT)
composer accuracy           # accuracy + performance report
composer encode -- "text"   # inspect tokens, hidden states and embedding
composer benchmark          # time each tensor operation
```

Optional reference data (development only, needs Python once):

```bash
pip install sentence-transformers
composer reference-embeddings   # per-dimension reference vectors
composer tokenizer-fixtures     # reference token ids
```

## License

Apache-2.0. The all-MiniLM-L6-v2 model weights are also Apache-2.0.
