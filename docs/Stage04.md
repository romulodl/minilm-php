# Stage 04: Six Transformer Encoder Layers

**Status:** Complete. 69 tests pass, 1 skipped (the Hugging Face tokenizer comparison from Stage 02, which still needs its fixture). **The PHP encoder reproduces the model's published reference similarities to all four published digits.**

## Goal

Assemble the Stage 03 operations into the complete BERT encoder of
all-MiniLM-L6-v2 (input embeddings followed by six transformer layers) and run
a real forward pass: token ids in, one contextual 384-dimensional vector per
token out.

## What was achieved

| Area | Result |
|---|---|
| Layers | `Embedding`, `Attention`, `FeedForward`, `LayerNorm`, `EncoderLayer`, `Encoder`, matching Hugging Face's `BertModel` |
| Correctness | Reproduces the sentence-transformers reference similarities **0.6660 / 0.1046 / 0.1411** exactly (4 decimals) |
| Padding | Attention mask support; trimming padding gives results identical (1e-12) to the masked full sequence |
| Debugging | `hiddenStates()` returns the output of the embeddings and of every layer (like `output_hidden_states=True`) |
| Speed | **16 tokens: 0.37 s with JIT**, 2.5 s without (measured, full 6 layers) |
| Memory | Whole encoder loaded in ~1 s, **309 MB** |
| Tools | `composer encode -- "text"` runs the encoder; `--bench N` times a forward pass |
| Tests | 12 new tests: each layer vs a loop-by-loop reference, plus the real model end to end |
| `composer test` | Now runs with JIT and a 1 GB memory limit: whole suite in ~8 s |

## Architecture

```mermaid
flowchart TD
    IDS["token ids [N]<br/>from Tokenizer::encode()"]

    subgraph EMB["Embedding"]
        W["word embeddings<br/>30,522 × 384<br/>(rows read on demand)"]
        P["position embeddings<br/>512 × 384"]
        T["token-type embeddings<br/>2 × 384"]
        SUM(("+"))
        LN0["LayerNorm"]
        W --> SUM
        P --> SUM
        T --> SUM
        SUM --> LN0
    end

    subgraph L["EncoderLayer × 6"]
        direction TB
        ATT["Attention<br/>12 heads × 32 dims<br/>+ output projection"]
        R1(("+"))
        LN1["LayerNorm"]
        FF["FeedForward<br/>384 → 1536 → GELU → 384"]
        R2(("+"))
        LN2["LayerNorm"]
        ATT --> R1 --> LN1 --> FF --> R2 --> LN2
    end

    OUT["hidden states [N, 384]<br/>(last_hidden_state)"]
    NEXT["Stage 05: mean pooling<br/>+ L2 normalisation"]

    IDS --> W
    IDS -. "position i" .-> P
    IDS -. "segment 0" .-> T
    LN0 -- "h₀" --> ATT
    LN0 -. "residual" .-> R1
    LN1 -. "residual" .-> R2
    LN2 -- "next layer / h₆" --> OUT
    OUT --> NEXT
```

BERT is a **post-LayerNorm** transformer: each block adds its input back
(residual connection) and only then normalises.

```
a   = LayerNorm(x + Attention(x))
out = LayerNorm(a + FeedForward(a))
```

### Inside the attention block

```mermaid
flowchart LR
    X["x [N, 384]"] --> Q["Q = x·Wqᵀ + bq"]
    X --> K["K = x·Wkᵀ + bk"]
    X --> V["V = x·Wvᵀ + bv"]

    subgraph HEAD["for each of 12 heads h (columns 32h … 32h+31)"]
        S["scores = Q_h · K_hᵀ / √32<br/>[N, N]"]
        M["softmax over keys<br/>padding columns → 0"]
        C["ctx_h = P · V_h<br/>[N, 32]"]
        S --> M --> C
    end

    Q --> S
    K --> S
    V --> C
    C --> CAT["concat 12 heads<br/>[N, 384]"]
    CAT --> O["· Woᵀ + bo"]
    O --> ADD(("+ x"))
    X -. residual .-> ADD
    ADD --> LN["LayerNorm"]
```

| Component | Weights | Multiply-adds per token | Share |
|---|---|---|---|
| Q, K, V projections | 3 × 384 × 384 | 442 K | 25% |
| Attention scores + context (12 heads) | none | 2 × N × 384 | small for short N |
| Attention output projection | 384 × 384 | 147 K | 8% |
| Feed-forward up (384 → 1536) | 1536 × 384 | 590 K | 33% |
| Feed-forward down (1536 → 384) | 384 × 1536 | 590 K | 33% |
| **Per layer** | 1.77 M parameters | **~1.77 M + 768·N** | |

## How it maps to Hugging Face

| Hugging Face (`transformers.models.bert`) | PHP class | Checkpoint prefix |
|---|---|---|
| `BertEmbeddings` | `Layers\Embedding` | `embeddings.*` |
| `BertSelfAttention` + `BertSelfOutput` (= `BertAttention`) | `Layers\Attention` | `encoder.layer.L.attention.*` |
| `BertIntermediate` + `BertOutput` | `Layers\FeedForward` | `encoder.layer.L.intermediate.*`, `encoder.layer.L.output.*` |
| `nn.LayerNorm` | `Layers\LayerNorm` | `….LayerNorm.weight/bias` |
| `BertLayer` | `Layers\EncoderLayer` | `encoder.layer.L` |
| `BertModel` (without pooler) | `Layers\Encoder` | all of the above |

Dropout layers are omitted because they do nothing at inference time. The
BERT pooler (`pooler.dense`) isn't used: sentence-transformers mean-pools
instead, and the converter already dropped it in Stage 01.

## Padding and the attention mask

`Tokenizer::encodeBatch()` pads shorter texts with `[PAD]` and an attention
mask of 0. There are two equivalent ways to run a padded encoding:

| Method | What it does | Cost |
|---|---|---|
| `forward($ids, $typeIds, $attentionMask)` | Runs the full padded sequence like Hugging Face. Masked columns get probability 0 in every softmax, so padding never reaches real tokens | Pays for the padding |
| **`encode($encoding)`** | Strips the trailing padding first, then runs only the real tokens | Pays only for real tokens |

The tests show that both give the same real-token outputs to 1e-12, and that
without the mask the `[PAD]` tokens *would* leak into the results. Since PHP
gains nothing from batching, `encode()` is the recommended path.

## Verification

### Reference check

The sentence-transformers documentation publishes the cosine similarities of
three example sentences under all-MiniLM-L6-v2. Mean-pooling and normalising
the PHP encoder's output gives the same numbers:

| Pair | Published | PHP |
|---|---|---|
| "The weather is lovely today." ↔ "It's so sunny outside!" | 0.6660 | **0.6660** |
| "The weather is lovely today." ↔ "He drove to the stadium." | 0.1046 | **0.1046** |
| "It's so sunny outside!" ↔ "He drove to the stadium." | 0.1411 | **0.1411** |

This end-to-end check covers every piece built so far: weight conversion,
tokenizer, embeddings, all 6 layers, the attention head split, scaling,
masking, GELU and every LayerNorm. A bug in any of them would show up in the
similarities.

### Tests

| Test file | What it covers |
|---|---|
| `LayersUnitTest` (6 tests) | Small random weights (hidden 8, 2 heads, intermediate 12). `LayerNorm`, `Attention` and `FeedForward` against **loop-by-loop implementations of the BERT formulas that do not use `Operations`**, to 1e-12; the attention mask matches the reference, and padded tokens' values cannot affect real tokens but *do* without the mask; `EncoderLayer` = attention then feed-forward; invalid head count rejected |
| `EncoderTest` (6 tests) | Real model: **published similarities to 5e-5**; paraphrase > 0.6 and unrelated < 0.2; 7 hidden states of the right shape, `hiddenStates()[6] == forward()`, embedding output equals LayerNorm(word + position + type) computed by hand; padded-with-mask = trimmed (1e-12) and the mask matters; token type changes the output; errors for empty input, more than 512 tokens, length mismatches, ids and token types out of range |

```
composer test
OK: 69 passed, 0 failed, 1 skipped, 4356 assertions (7.73s)
```

## Measurements

Full 6-layer forward pass, measured with `tools/encode.php --bench N` (best of 3,
after a warm-up, one CPU core, PHP 8.4):

| Tokens | JIT on | JIT off |
|---|---|---|
| 8 | 0.19 s | 1.23 s |
| 16 | **0.37 s** | **2.53 s** |
| 32 | 0.76 s | – |
| 64 | 1.51 s | 10.7 s |
| 128 | 3.13 s | – |
| 256 (maximum) | 6.70 s | – |

Time grows almost linearly with length: the Linear layers dominate, and
attention's quadratic part stays small up to 256 tokens. These numbers agree
with the Stage 03 projections (e.g. 365 ms projected vs 373 ms measured for 16
tokens).

| Metric | Value |
|---|---|
| Encoder load time | ~1 s |
| Encoder memory | 309 MB (word-embedding table read on demand) |
| Peak during the full test suite | ~640 MB (several model copies held by different tests) |
| Typical sentence (8–20 tokens), JIT on | 0.2–0.5 s |

## Usage

```php
use MinilmPhp\Layers\Encoder;
use MinilmPhp\Model\ModelLoader;
use MinilmPhp\Tokenizer\Tokenizer;

$dir = __DIR__ . '/models/all-minilm-l6-v2';
$encoder = Encoder::fromLoader(ModelLoader::load($dir));   // load once, reuse
$tokenizer = Tokenizer::fromDirectory($dir);

$hidden = $encoder->encode($tokenizer->encode('The weather is lovely today.'));
$hidden->shape();   // [8, 384]: one vector per token, [CLS] … [SEP]

// Every intermediate result, for debugging:
$states = $encoder->hiddenStates($tokenizer->encode('Hello')->ids);   // 7 matrices
```

```bash
composer encode -- "The weather is lovely today." "It's so sunny outside!"
composer encode -- --bench 64
```

## Components

| File | Responsibility |
|---|---|
| `src/Layers/LayerNorm.php` | γ/β normalisation layer |
| `src/Layers/Embedding.php` | word + position + token-type embeddings, LayerNorm; word rows read on demand |
| `src/Layers/Attention.php` | 12-head self-attention, output projection, residual, LayerNorm |
| `src/Layers/FeedForward.php` | 384 → 1536 → GELU → 384, residual, LayerNorm |
| `src/Layers/EncoderLayer.php` | Attention followed by FeedForward |
| `src/Layers/Encoder.php` | Embedding + 6 layers; `forward()`, `encode()`, `hiddenStates()` |
| `tools/encode.php` | Command-line encoder and forward-pass benchmark |

## Findings and decisions

1. **The pipeline is numerically right.** Matching all three published similarities to
   four decimals is strong evidence that weights, tokenizer and every layer agree
   with the original model. Stage 06 will tighten this to per-dimension comparisons.
2. **Batching brings no speed-up in PHP.** The kernel's cost is per multiply-add,
   so `encode()` runs each text at its real length rather than paying for padding.
3. **Layers own their residual and LayerNorm**, as in Hugging Face, so the classes
   map one-to-one onto the checkpoint names and the reference code.
4. **The test suite now runs with JIT** (`composer test`): 7.7 s instead of over 30 s.

## Next: Stage 05

Mean pooling and L2 normalisation: average the token vectors (respecting the
attention mask), normalise to unit length, and wrap tokenizer + encoder +
pooling into the `MiniLM` model class and the `Embeddings` / `Similarity` tasks
from the project plan, producing the final 384-dimensional sentence embedding.
