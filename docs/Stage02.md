# Stage 02: WordPiece Tokenizer

**Status:** Complete. 34 tests pass. The Hugging Face reference comparison is
ready, but its fixture has not been generated yet (see [Open item](#open-item)).

## Goal

Turn raw text into the token ids that all-MiniLM-L6-v2 expects, exactly as the
original tokenizer does, in pure PHP.

```
"Hello, world!"  →  [CLS] hello , world ! [SEP]  →  101 7592 1010 2088 999 102
```

## What was achieved

| Area | Result |
|---|---|
| Vocabulary | `vocab.txt` (30,522 tokens) loads in ~8 ms |
| Normalisation | Text cleaning, CJK spacing, accent stripping and lowercasing, following `BertNormalizer` |
| Word splitting | Splits on whitespace and on every punctuation character, following `BertPreTokenizer` |
| Sub-words | Greedy longest-match WordPiece with `##` continuations and `[UNK]` |
| Model input | `[CLS] … [SEP]` template, truncation to 256 tokens, batch padding with attention masks |
| Special tokens | `[CLS]`, `[SEP]`, `[MASK]`, … typed literally in the text are recognised, as in Hugging Face |
| Decoding | `decode()` turns ids back into readable text, for debugging |
| Speed | ~1.2 million tokens/s on varied text (~0.04 ms per 20-word sentence) |
| Tests | 20 new tests: unit tests on a hand-made vocabulary, plus checks against the real vocabulary |

## Which tokenizer is being reproduced

sentence-transformers uses Hugging Face's Rust "fast" tokenizer. Its
configuration is in the model's `tokenizer.json`, and each part maps to one
PHP class:

| `tokenizer.json` | Setting | PHP class |
|---|---|---|
| `normalizer` | `BertNormalizer` (clean_text, handle_chinese_chars, strip_accents = lowercase, lowercase) | `BertNormalizer` |
| `pre_tokenizer` | `BertPreTokenizer` | `BertPreTokenizer` |
| `model` | `WordPiece` (`[UNK]`, `##`, max 100 chars per word) | `WordPiece` |
| `post_processor` | `[CLS] $A [SEP]`, all type ids 0 | `Tokenizer::encode()` |
| `added_tokens` | `[PAD]` 0, `[UNK]` 100, `[CLS]` 101, `[SEP]` 102, `[MASK]` 103 | `Tokenizer::segments()` |
| `truncation` | `max_seq_length` 256 from `sentence_bert_config.json` | `Tokenizer::encode()` |

## Pipeline

```mermaid
flowchart TD
    IN["Input text (UTF-8)<br/>&quot;Héllo, wörld! [SEP] I can't&quot;"]

    SP["1. Split out special tokens<br/>exact, case-sensitive match on [PAD] [UNK] [CLS] [SEP] [MASK]"]

    subgraph N["2. BertNormalizer (per text segment)"]
        N0["Repair invalid UTF-8"]
        N1["clean_text<br/>remove NUL, U+FFFD, Cc/Cf/Cn/Co<br/>whitespace → space"]
        N2["handle_chinese_chars<br/>space around CJK ideographs"]
        N3["strip_accents<br/>NFD, then drop Mn marks"]
        N4["lowercase<br/>character by character"]
        N0 --> N1 --> N2 --> N3 --> N4
    end

    PT["3. BertPreTokenizer<br/>split on whitespace;<br/>each punctuation mark becomes its own word"]

    subgraph W["4. WordPiece (per word, cached)"]
        W0{"over 100<br/>characters?"}
        W1{"whole word<br/>in vocabulary?"}
        W2["Greedy longest match<br/>left to right, ## after the first piece"]
        W3{"every part<br/>matched?"}
        UNK["[UNK] (100)"]
        IDS["piece ids"]
        W0 -- yes --> UNK
        W0 -- no --> W1
        W1 -- yes --> IDS
        W1 -- no --> W2 --> W3
        W3 -- yes --> IDS
        W3 -- no --> UNK
    end

    TR["5. Truncate to maxLength − 2 pieces (254)"]
    TP["6. Template: [CLS] pieces [SEP]"]
    ENC["Encoding<br/>ids · tokens · typeIds · attentionMask"]
    BATCH["encodeBatch: pad with [PAD] (0),<br/>attention mask 0, to the longest text"]

    IN --> SP
    SP -- "text segments" --> N0
    SP -- "special-token ids" --> TR
    N4 --> PT --> W0
    IDS --> TR
    UNK --> TR
    TR --> TP --> ENC --> BATCH
```

### Worked example

| Step | Result |
|---|---|
| Input | `Héllo, wörld! [SEP] I can't` |
| 1. Special tokens | `Héllo, wörld! ` · **102** · ` I can't` |
| 2. Normalise | `hello, world! ` · **102** · ` i can't` |
| 3. Words | `hello` `,` `world` `!` · **102** · `i` `can` `'` `t` |
| 4. WordPiece | 7592 1010 2088 999 · **102** · 1045 2064 1005 1056 |
| 6. Template | **101** 7592 1010 2088 999 102 1045 2064 1005 1056 **102** |

## Rules in detail

### 1. Text cleaning (`clean_text`)

| Input | Output | Why |
|---|---|---|
| `a\0b`, `a\u{FFFD}b` | `ab` | NUL and the replacement character are removed |
| `a\u{200B}b` (zero-width space) | `ab` | category Cf (format) is removed, **not** turned into a space |
| `a\x7Fb`, `a\vb` | `ab` | category Cc (control) is removed, even though `\v` is whitespace |
| `a\tb`, `a\u{00A0}b`, `a\u{3000}b`, `a\u{2028}b` | `a b` | tab/newline/CR, space separators (Zs) and line/paragraph separators become spaces |

### 2. Chinese characters

CJK ideographs (U+4E00–9FFF, U+3400–4DBF, U+F900–FAFF and the supplementary
blocks) get spaces around them, so each becomes a separate word. Japanese kana
and Korean hangul are not included: they go through WordPiece like any other
script (`こんにちは` → `こ ##ん ##に ##ち ##は`).

### 3. Accent stripping

Unicode NFD decomposition followed by removal of non-spacing marks (Mn):
`café` → `cafe`, `İstanbul` → `istanbul`. It uses `Normalizer` from **ext-intl**.
Full-width letters (`ＦＵＬＬ`) are *not* folded to ASCII, because that would
need NFKD, which the reference does not apply. They become `[UNK]`, just as in
Hugging Face.

### 4. Lowercasing

Done one character at a time. This matters for Greek: since PHP 8.3,
`mb_strtolower('ΣΑΣ')` gives `σας` (word-final sigma ς), but the reference gives
`σασ`. Text containing `Σ` is therefore lowercased one character at a time; all
other text is lowercased in one call (or with `strtolower()` for pure ASCII).

### 5. Punctuation

Any ASCII punctuation (which includes the symbols `$ + < = > ^ \` | ~`) or any
Unicode punctuation (category P*) becomes its own word:
`$5.99` → `$` `5` `.` `99`, `«a»` → `«` `a` `»`. Non-ASCII symbols such as `€`
or emoji are *not* punctuation, so `x€y` stays one word (and becomes `[UNK]`).

### 6. WordPiece

Greedy longest match, **without backtracking**. With the real vocabulary,
`unaffable` → `una ##ffa ##ble`. If the longest prefix leads to a dead end, the
whole word becomes `[UNK]` instead of trying a shorter prefix. The unit tests pin
this behaviour down. Words longer than 100 characters are `[UNK]` even if
they appear in the vocabulary.

## Components

| File | Responsibility |
|---|---|
| `src/Tokenizer/Vocabulary.php` | `vocab.txt` ↔ id map; line number = id |
| `src/Tokenizer/BertNormalizer.php` | Cleaning, CJK spacing, accent stripping, lowercasing |
| `src/Tokenizer/BertPreTokenizer.php` | Whitespace and punctuation splitting |
| `src/Tokenizer/WordPiece.php` | Greedy longest-match sub-word splitting, with a per-word cache |
| `src/Tokenizer/Encoding.php` | Value object: ids, tokens, type ids, attention mask; `padTo()` |
| `src/Tokenizer/Tokenizer.php` | Full pipeline: `encode()`, `encodeBatch()`, `tokenize()`, `decode()`, `fromDirectory()` |
| `tools/generate-tokenizer-fixtures.py` | **Development only**: produces Hugging Face reference ids for the tests |

## Usage

```php
use MinilmPhp\Tokenizer\Tokenizer;

$tokenizer = Tokenizer::fromDirectory(__DIR__ . '/models/all-minilm-l6-v2');

$enc = $tokenizer->encode('Hello, world!');
$enc->tokens;         // ["[CLS]", "hello", ",", "world", "!", "[SEP]"]
$enc->ids;            // [101, 7592, 1010, 2088, 999, 102]
$enc->attentionMask;  // [1, 1, 1, 1, 1, 1]

// Several texts, padded to the same length for one forward pass.
[$a, $b] = $tokenizer->encodeBatch(['Short one', 'A somewhat longer sentence here']);
$a->attentionMask;    // [1, 1, 1, 1, 0, 0, 0]

// Custom length limit (includes [CLS] and [SEP]).
$tokenizer->encode($longText, maxLength: 128);

// Back to text, for debugging.
$tokenizer->decode($enc->ids);   // "hello, world!"
```

## Verification

| Test file | What it covers |
|---|---|
| `TokenizerUnitTest` (14 tests) | Vocabulary loading (CRLF, blank lines, duplicates); every cleaning rule; accents; Σ; CJK vs kana; invalid UTF-8; punctuation incl. Unicode P* and `€`; greedy no-backtracking; 100-character limit; template, truncation, empty input; literal special tokens; batch padding; decode |
| `RealTokenizerTest` (5 tests) | Real vocabulary: special token ids, max length 256; known encodings (`Hello, world!`, `unaffable`, accents, contractions, CJK with `[UNK]`, emoji); truncation to 256; decode round trip; throughput |
| `ReferenceFixtureTest` (1 test) | Compares 23 tricky inputs with Hugging Face's own tokenizer output, once the fixture exists |

```
OK: 34 passed, 0 failed, 1 skipped, 328 assertions
```

A bug found by the tests and fixed: an over-long word (more than 100
characters) that existed in the vocabulary skipped the length limit, because
the whole-word lookup ran before the length check. The order now matches the
reference.

## Measurements

| Metric | Value |
|---|---|
| Vocabulary load | ~8 ms |
| Throughput, varied text (2,000 random 20-word sentences) | ~1.2 million tokens/s |
| Time per sentence | ~0.04 ms |
| Throughput, repetitive text (word cache warm) | ~6 million tokens/s |

Tokenization is far cheaper than the model itself, which will take
milliseconds to seconds per sentence, so it needs no further optimisation.

## Requirements added

`composer.json` now declares `ext-intl` (NFD normalisation for accent stripping)
and `ext-mbstring` (UTF-8 handling). Both ship with almost every PHP build. No
Composer packages are needed at runtime.

## Open item

**Comparison with Hugging Face's own tokenizer.** The expected values in the
tests are well-known outputs of the BERT uncased vocabulary. The strongest check
is a direct comparison with Hugging Face's library, which is ready but needs one
development-time step:

```bash
pip install tokenizers
composer tokenizer-fixtures     # writes tests/fixtures/tokenizer-reference.json
composer test                   # ReferenceFixtureTest now runs instead of skipping
```

The 23 fixture cases cover the riskiest areas: control and zero-width
characters, the CJK range boundaries, full-width letters, Greek sigma, emoji
with skin-tone modifiers, ligatures (`ﬁ`), mixed scripts, literal special
tokens, words over 100 characters and truncation.

## Next: Stage 03

Tensor operations and matrix multiplication. The first decision is the weight
storage layout: plain PHP arrays (~293 MB, fastest access) or `SplFixedArray`
(~173 MB, slower access). Both will be benchmarked on the 384 × 1536
feed-forward multiply that dominates the model's run time.
