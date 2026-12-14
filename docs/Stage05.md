# Stage 05: Mean Pooling, Normalisation and the Public API

**Status:** Complete. One call turns text into the final 384-dimensional sentence embedding.

## Goal

Turn the encoder's per-token vectors into one sentence vector, the way
sentence-transformers does for all-MiniLM-L6-v2, and package the whole
pipeline behind a small public API: `MiniLM`, `Embeddings` and `Similarity`.

## What was achieved

| Area | Result |
|---|---|
| Pooling | `MeanPooling`: mask-aware average over tokens, `[CLS]` and `[SEP]` included, as in sentence-transformers |
| Normalisation | `Normalize`: L2 to unit length, zero-safe like PyTorch's `F.normalize` |
| Model | `MiniLM::load()` + `embed()` / `embedMany()`, configured from `modules.json` and `pooling_config.json` |
| Service | `Tasks\Embeddings`: LRU cache, compact float32 storage format (1,536 bytes per vector) |
| Search | `Tasks\Similarity`: `compare()`, `rank()`, `matrix()`, `search()` |
| Helpers | `Tensor\Vector`: `dot`, `norm`, `normalize`, `cosine` |
| Tests | 17 new tests; reproduces the published 0.6660 similarity and the 0.7035 top search hit through the public API |

## Pipeline

sentence-transformers describes the model as three modules in `modules.json`.
Each maps to one PHP step:

```mermaid
flowchart LR
    T["text"] --> TOK["Tokenizer<br/>(Stage 02)"]
    TOK --> ENC["Encoder<br/>embeddings + 6 layers<br/>(Stage 04)"]
    ENC -- "token vectors [N, 384]" --> POOL["MeanPooling<br/>average over real tokens"]
    POOL -- "[384]" --> NORM["Normalize<br/>scale to length 1"]
    NORM --> V["sentence embedding<br/>384 floats, ‖v‖ = 1"]

    M0["0_Transformer"] -.-> ENC
    M1["1_Pooling<br/>pooling_mode_mean_tokens"] -.-> POOL
    M2["2_Normalize"] -.-> NORM
```

| `modules.json` entry | Configuration | PHP |
|---|---|---|
| `sentence_transformers.models.Transformer` | `max_seq_length: 256` | `Tokenizer` + `Encoder` |
| `sentence_transformers.models.Pooling` (`1_Pooling`) | `pooling_mode_mean_tokens: true`, all other modes false | `MeanPooling` (other modes are rejected with a clear error) |
| `sentence_transformers.models.Normalize` (`2_Normalize`) | none | `Normalize` (applied only if listed) |

### Mean pooling

```
sentence[d] = Σᵢ mask[i] · hidden[i][d]  /  max(Σᵢ mask[i], 1e-9)
```

- `[CLS]` and `[SEP]` have mask 1, so they are **included**, as in
  sentence-transformers. Only padding is excluded.
- The `1e-9` floor copies sentence-transformers. A fully masked input gives a
  zero vector instead of NaN.
- `MiniLM::embed()` runs each text at its real length, so there is no padding to
  exclude; the mask path exists for callers who pool padded output themselves.

### Normalisation

`v / max(‖v‖, 1e-12)`, like `torch.nn.functional.normalize`. With unit
vectors, cosine similarity is a dot product.

## Public API

```mermaid
classDiagram
    class MiniLM {
        +load(directory) MiniLM$
        +embed(text) float[384]
        +embedMany(texts) float[][]
        +dimensions() int
        +maxLength() int
        +normalizes() bool
        +tokenizer() Tokenizer
        +encoder() Encoder
    }
    class Embeddings {
        +embed(text) float[384]
        +embedMany(texts) float[][]
        +dimensions() int
        +cacheCount() int
        +toBinary(vector) string$
        +fromBinary(binary) float[]$
    }
    class Similarity {
        +compare(a, b) float
        +rank(query, documents, topK) hits
        +cosine(a, b) float$
        +matrix(vectors) float[][]$
        +search(query, corpus, topK) hits$
    }
    Embeddings --> MiniLM : uses
    Similarity --> Embeddings : uses
    MiniLM --> Tokenizer
    MiniLM --> Encoder
    MiniLM --> MeanPooling
    MiniLM --> Normalize
```

### Embed text

```php
use MinilmPhp\Model\MiniLM;

$model = MiniLM::load(__DIR__ . '/models/all-minilm-l6-v2');   // ~1 s, ~310 MB: load once, reuse

$vector = $model->embed('The weather is lovely today.');      // 384 floats, length 1
$vectors = $model->embedMany(['First text.', 'Second text.']);
```

### Application service: cache and storage

```php
use MinilmPhp\Tasks\Embeddings;

$embeddings = new Embeddings($model, cacheSize: 1000);   // LRU; repeated texts are free

$v = $embeddings->embed($text);
$pdo->prepare('INSERT INTO docs (text, vector) VALUES (?, ?)')
    ->execute([$text, Embeddings::toBinary($v)]);          // 1,536-byte BLOB

$v = Embeddings::fromBinary($row['vector']);               // back to 384 floats
```

`toBinary()` stores little-endian float32, the original model's own
precision. Cosine similarities change by less than 1e-7 after a round trip
(tested).

### Similarity and semantic search

```php
use MinilmPhp\Tasks\Similarity;

$similarity = new Similarity($embeddings);

$similarity->compare('The weather is lovely today.', "It's so sunny outside!");   // 0.666

$similarity->rank('A man is eating pasta.', [
    'A man is riding a horse.',
    'A man is eating food.',
    'A monkey is playing drums.',
], topK: 2);
// [['index' => 1, 'text' => 'A man is eating food.',    'score' => 0.7035],
//  ['index' => 0, 'text' => 'A man is riding a horse.', 'score' => 0.1889]]

// Vectors you already stored:
Similarity::search($queryVector, $storedVectors, topK: 10);   // [['index' => …, 'score' => …], …]
Similarity::matrix($vectors);                                 // all pairwise similarities
```

`search()` is a linear scan, fine for thousands of vectors. For millions, store
the vectors in a vector database (pgvector, etc.) and use this package only to
embed.

## Components

| File | Responsibility |
|---|---|
| `src/Pooling/MeanPooling.php` | Mask-aware mean over token vectors; validates the pooling config |
| `src/Pooling/Normalize.php` | L2 normalisation |
| `src/Tensor/Vector.php` | `dot`, `norm`, `normalize`, `cosine` |
| `src/Model/MiniLM.php` | Complete model: tokenizer → encoder → pooling → normalisation |
| `src/Tasks/Embeddings.php` | Cached embedding service; float32 binary format |
| `src/Tasks/Similarity.php` | Pairwise similarity, similarity matrix, semantic search |
| `tests/SharedModel.php` | One model instance shared by all real-model tests (saves ~310 MB per class) |

## Verification

| Test file | What it covers |
|---|---|
| `PoolingTest` (5 tests) | Mean by hand; padding excluded and equal to the unpadded mean; fully masked gives zeros, not NaN; pooling config accepts mean, rejects cls/max/mixed; normalisation to unit length, zero-safe; `Vector` helpers |
| `TasksTest` (6 tests) | Binary round trip and length check; similarity matrix incl. zero vector; search ordering, stable ties, `topK`; **LRU cache eviction order**; binary storage preserves similarity to 1e-7; `compare()` = 0.6660 and `rank()` top hit 0.7035 on the real model |
| `MiniLMTest` (6 tests) | 384 dims, max length 256, normalisation from `modules.json`; unit length and deterministic; `embed()` equals mean-pool + normalise computed by hand; `embedMany()` = `embed()`; text past 256 tokens has no effect; edge inputs (empty, spaces, emoji, control characters, literal special tokens) give valid unit vectors |

## Performance

`embed()` costs the encoder forward pass plus under 1 ms for tokenizing and pooling:

| Tokens | JIT on |
|---|---|
| 5 | 120 ms |
| 20 | 463 ms |
| 56 | 1.3 s |

A cache hit in `Embeddings` costs microseconds.

## Next: Stage 06

Accuracy benchmarking against the original Python model: see [Stage06.md](Stage06.md).
