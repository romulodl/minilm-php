# What the cache saved and what it cost

Neither optimization qualifies. The usual tracing CLI did not populate a file cache. Reading manually populated scripts saved compilation but slowed the model and inference. A single decoded projection was faster to load, but the full set did not fit in OPcache and its validation alone cost more than ordinary model construction.

## Starting point

`handoff/` records the dirty working tree at 3b16db0dfd3e9c1bf3f7a05ddb5ead2db3935c80, not a checkout of that commit. All 852 paths, modes and SHA256s matched the independent snapshot `/private/tmp/minilm5.Ewh7cNzK/snapshot`. The two copies had independent vendor trees. Their models link directly to the same original directory, opened for reading only. Both loaded 384 dimensions. See `*.paths`, `manifest.json`, `protected`, `before`, `after`, `recover`. The only later experimental source change was the external candidate loader, SHA256 `8dc9e1ba6885abb98ea2f4fb98259bf8a841085a636288eb4a535f61e5be6f79`.

Herd 8.4.28, Darwin arm64, XDEBUG_MODE=off, 1G limit, OPcache 128 MiB, CLI tracing on, kind 5, 128M JIT buffer. Default timestamps, 2 s update protection and revalidation, no size cap or blacklist. Each configuration has its own binary, extensions, ini files, settings and status in the raw records. Homebrew 8.5.13 results are diagnostic. Filesystem warm, no parallel timing. Composer passed 119 tests, 60,354 assertions, two optional skips. All 25 published similarities matched at four places. Layer 5.47 ms. Unchanged benchmark load 134.943 ms, steady median/p95 159.061/163.276 ms, PHP peak 221,119,392 bytes. Serialized seven-input SHA256 `3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57`. No integration to retest.

PHP starts with Herd's configured loader. The CLI checks options, JIT and memory before Composer, selects the relative model directory and sets round-trip JSON precision. MiniLM checks pooling and modules, builds the vocabulary/tokenizer, and constructs the encoder. ModelLoader requires weights.php, checks format and binary size, optionally checks SHA256, opens weights.bin rb and reads config. Encoder construction loads type embeddings, layer norms, biases and the six layers' attention and feed-forward weights. Word rows and the growing position prefix stay lazy. Worker children reopen the handle. `readBytes` seeks and reads; ordinary rows use little-endian g, matrix rows use unpack at offsets. LinearProjections selects the stream layout through `projectionBlocks`. First embed tokenizes, runs the layers, pools and normalizes. Dense code loads on demand, not during model construction. EmbeddingStream formats JSON lines or binary, writes in order and PHP releases the model on exit. The W1 clock includes all this and shutdown.

## Source cache

The identical-code controls gave the following paired differences in ms. Positive means the second configuration was faster. Changing order changed the sign. A few large excursions make the side medians less reliable than paired differences alone.

|Control|Side medians|Paired median|MAD|Relative MAD|Positive pairs|
|---|---:|---:|---:|---:|---:|
|A|1573.830 / 1562.990|4.730|13.945|0.886%|8/10|
|B|1587.404 / 1583.582|-1.553|3.398|0.214%|4/10|

The predeclared robust bound was 20.785813438023865 ms for each of two differences in each comparison. See `plan.md`, `threshold` and all differences in `results.txt`.

The flag alone reported a path but stored **zero files** on both W1 series. First attempts took 1612.799 and 1648.438 ms. The next ten observations are not warm-cache evidence. The same Composer probe created zero files with tracing and five with JIT off on both versions. A fresh tracing reader logged `File cached script loaded into memory`, not just `Cached script`. See `c*.status`, `use*`, `warm-reader.err` with 47 loads and the two `verify*.err` files. No per-file hit counter was assumed. The correction was declared before the separate warm runs. Only unscored setup used JIT off. An empty path on the left excluded persistent caching.

|W1 ms|Baseline median/p95|Flag or warm median/p95|Saved ms|Speedup|Time reduction|Texts/s left/right|
|---|---:|---:|---:|---:|---:|---:|
|Flag A, no files|1603.568/1655.630|1603.000/1646.804|0.568|1.0004|0.04%|4.37/4.37|
|Flag B, no files|1610.760/1618.063|1614.086/1627.288|-3.326|0.9979|-0.21%|4.35/4.34|
|Primed A|1589.269/1620.297|7335.452/7384.163|-5746.182|0.2167|-361.56%|4.40/0.95|
|Primed B|1616.672/1631.723|7437.563/7527.381|-5820.891|0.2174|-360.05%|4.33/0.94|

Priming took 5551.921 + 31.164 ms and 5625.521 + 32.470 ms for seven CLI starts and the kernel compile pass. Each produced 49 files, 1,221,016 logical bytes, 1,318,912 allocated. No break-even: all 20 warm pairs lost. CLI SHA256 `cabac72fb4bca83bd6121f8ae76d797321f4e991b033668041e3af204766c118` throughout, including W2. `warm.jsonl` retains the first warm run and every process. W2 wall 402.447 vs 1986.593 ms, two samples each. W3 was not practical given the repeated-call slowdown, so no bulk result. The source steady run exceeded the command timeout during observation A1. `steady.jsonl` preserves the incomplete run. Its warmup process medians were 163.082 vs 4422.676 ms, not acceptance scores.

|Separate diagnostics, median ms|Plain|Primed|
|---|---:|---:|
|Empty process wall|31.035|30.348|
|Composer internal|0.921|0.217|
|Composer plus selected classes|2.871|0.600|
|DenseKernel|3.418|0.164|
|DenseTallKernel|2.824|0.145|
|DenseAttentionKernel|1.618|0.103|
|Autoload and model internal|135.290|377.307|
|First Hello!|28.564|254.266|
|Second|10.601|253.608|
|Third|9.958|252.851|

Round 6's two main kernels still cost roughly 6.24 ms together when both load. About 5.93 ms of that was avoidable in isolation. Not every input loads all three. These overlapping probes do not isolate parser, compiler, binary read or JIT CPU time. The model and repeat calls dominate. In the embed diagnostic the ordinary process consumed JIT buffer space, while the primed reader reported tracing on but buffer free stayed at 134,213,784 bytes. This is consistent with restored opcodes missing hot traces. It is not evidence of saved machine code or proof of a particular internal cause. No tracing flags were changed to improve the score.

The version-specific subdirectory mirrors absolute paths. `probe.jsonl` shows one, one, two, new for initial fill, fresh read, different path and edited source. The changed entry disappeared. Missing and read-only paths retained ini strings but no active status path. All eight fallback probes returned exact Hello! output, including no pcntl, restricted status, disabled status, OPcache off and JIT off. Existing CLI JIT warnings remained. Plain and primed empty, single, Unicode, JSONL binary, invalid JSON/UTF-8 and two-worker outputs, errors and exits matched. See `fallback.jsonl` and `unavailable.txt`.

## One block

Model SHA256 `2dede00453eceea79eada424e78bfb0781b6782325a848152ada78b1b3aa4aef`. Layer zero `encoder.layer.0.intermediate.dense.weight` is 1536 by 384 at byte 50,042,880. Of 32 groups of 48 output rows, the loader fits floor of 8192/384 = 21 groups, then 10 and 1. The opposite direction fits 5, 2 and 1 groups at width 1536. The largest part covers bytes [50042880,51591168). Each stream s concatenates original rows 48g+s for g=0..20. Matrix data is a list of 48 lists of 8064 doubles, 387,072 values. ProjectionBlocks repeats the same Matrix reference at offsets 384g. No packed integers survive. The JIT path unpacks little-endian P pairs, masks signed shifts and scales normal significands. Exceptional exponents, including signed zero, subnormal, infinity or NaN, delegate the stream to g. The interpreter merges unpacked rows. No integer literal conversion was needed.

`block.php` compares the entire ordered structure strictly to production projectionBlocks, compares every binary64 stream, inverts the permutation and compares all little-endian F32 bytes. Original and reconstructed SHA256 `7f2ac3d36ef2fb3e482bbfca698d23ceb19eab07e799e4343a984ddfc5b9e959`, stream-order little-endian doubles `26dbf0b352338f1a6dbb9316f1f4bbedbd24c7dd32b6d0b5586d8e2c29505f15`. One deterministic var_export at precision -1 took 111.239 ms, peak live/reserved 33,275,800/36,601,856 bytes. Source 13,057,453 bytes, SHA256 `cccd473485c4851a71dcdbbf336d594d1882519149421b3a4cc7bbd81124e8f1`. Both versions used that source with separate binaries. A diagnostic read took 0.203 ms vs 4.357 ms assembling and decoding already-read bytes. Direct require took 89.663/84.040 ms on 8.4/8.5.

|Default checks|R7 median/p95 ms|Require + Matrix median/p95|Ratio|Reduction|Whole process left/right ms|Fill require/wall ms|
|---|---:|---:|---:|---:|---:|---:|
|8.4 A|5.038/6.148|2.835/3.331|0.56268|43.73%|75.452/74.379|94.415/250.918|
|8.4 B|4.999/5.191|2.826/3.106|0.56539|43.46%|75.993/73.702|92.705/246.382|
|8.5 diagnostic|3.344/3.475|1.861/2.094|0.55635|44.37%|73.014/72.949|89.385/247.577|

Whole process includes ps and full verification. Binary 6,197,808 bytes, 6,201,344 allocated. Default vs disabled consistency checks on 8.4 A: 2.835 vs 1.380 ms, wall down 1.459 ms or 1.96%. On 8.5: 1.861 vs 1.420, wall down 0.679 ms or 0.93%. Live deltas identical, peak RSS within 0.1 MiB. Those are separate diagnostics, not paired causal estimates. Disabling a corruption check is not recommended.

8.4 A R7 vs cached live increase 6,514,296 vs 1,264 bytes, peak live 8,810,880 vs 6,853,424. Current RSS 38,208 vs 36,432 KiB, peak RSS 39,124,992 vs 43,515,904 bytes. 8.5 current RSS 34,912 vs 32,512 KiB, peak 35,749,888 vs 39,485,440 bytes. OPcache usage rose by about the binary size. Assignment and projection construction did not allocate a second block. Mutating one copied row added about 137 KB. Together with the reader logs these support immutable OPcache storage with copy-on-write, not zero-copy disk access. The temporary peak and check sensitivity indicate transfer costs. Per-element fixups were not independently observable.

## Full candidate rejected

Only after B passed, the external candidate used a fixed private root, no concurrent writers, pinned manifest digest, version, full model, index and generated source SHA256 checks before require. The trusted owner controls both PHP and binary cache directories. No manifest-supplied filenames. The generator published a fresh directory after verifying every projection against R7 and the source. The other small tensors and lazy embeddings stayed on the original path. See `full-cache/rejected.patch`. This is a fixture-specific prototype, not a general cache interface.

36 projections, 60 files, 10,616,832 values, SHA256 `db15c65c649638790db8306aebdc865704ee8a2aaf4c1a16a5038aa88c7feabb`. Generation 7224.858 ms, peak live/reserved/RSS 78,943,688/80,183,296/108,724,224 bytes. PHP 357,140,894 bytes, largest 13,070,502, manifest 8,348, binaries 170,148,672. Extra logical storage 527,297,914 bytes. Fill 5284.385 ms, setup about 12.51 s. No break-even against ordinary CLI. Separate median hashing costs 213.881 ms model and 853.080 ms generated files. Discovery and verification together took 1066.567 ms initially and 1049.999 ms on reload.

Even with no application binaries competing, only 44/60 remained cached. The loader fell back on the first uncached part. The first encoder build left 1,304,880 bytes free. Peak RSS reached 237,453,312 bytes, PHP peak live 100,941,688 and reserved 102,268,928. After release RSS was still 201,840 KiB. No private/shared breakdown or long-run leak conclusion. Repeated model loads are in `full-cache/check.jsonl`. Partial-path benchmark load 1212.635 ms and steady 3935.765 ms vs disabled 141.683/166.998 and unavailable 140.683/163.836. Each is one diagnostic process, not scored. Seven-input hashes matched. The candidate could not serve a complete cached model under the required settings. Per the conditional plan no partial W1 or steady score substitutes for full coverage. No production integration, ranking campaign or expanded candidate test suite. No claim of full safety, trace coverage or worker memory acceptance.

## Individual gates

|Gate|Verdict|Evidence or limit|
|---|---|---|
|G1|PASS|852 verified|
|G2|PASS|15 protected checks|
|G3|PASS|Paths and independent loaders|
|G4|PASS|Herd scored|
|G5|PASS|Tracing status verified, not trace formation|
|G6|PASS|119 tests|
|G7|PASS|25/25|
|G8|PASS|Seven exact|
|G9|PASS|Production unchanged|
|G10|PASS|Suite and CLI probes|
|G11|PASS|No arithmetic edits|
|G12|PASS|Fallback outputs|
|A1|PASS|Manual reader verified only|
|A2|PASS|Separate fill and inventory|
|A3|PASS|Both controls|
|A4|PASS|Frozen threshold|
|A5|INCOMPLETE|A slower|
|A6|INCOMPLETE|B slower|
|A7|PASS|Exact CLI|
|A8|PASS|JIT on, kind 5, not proof of useful traces|
|A9|INCOMPLETE|Timeout, warmup regressed|
|A10|PASS|Runtime-only|
|B1|PASS|21 segments|
|B2|PASS|Strict layout|
|B3|PASS|All F32 bytes|
|B4|PASS|Direct and cached verification|
|B5|PASS|Default checks|
|B6|PASS|0.56268|
|B7|PASS|0.56539|
|B8|PASS|Separate checks-off runs|
|B9|PASS|8.5 diagnostic|
|B10|PASS|Raw memory and disk|
|B11|PASS|Generation after screen|
|C1|PASS|Explicit opt-in only|
|C2|PASS|Authoritative binary|
|C3|PASS|R7 fallback|
|C4|INCOMPLETE|No complete runtime coverage|
|C5|INCOMPLETE|Prototype only, trust tests incomplete|
|C6|PASS|No format changes|
|C7|PASS|All projections|
|C8|PASS|Diagnostic output exact|
|C9|INCOMPLETE|No complete candidate rankings|
|C10|INCOMPLETE|No eligible A|
|C11|INCOMPLETE|No eligible B|
|C12|INCOMPLETE|Partial fallback only|
|C13|INCOMPLETE|No eligible A|
|C14|INCOMPLETE|No eligible B|
|C15|INCOMPLETE|Hot traces not established|
|C16|INCOMPLETE|Diagnostics only|
|C17|INCOMPLETE|RSS measured on partial path only|
|C18|INCOMPLETE|No long-run evidence|
|C19|PASS|Build and fill recorded|
|C20|PASS|Sizes recorded|
|C21|INCOMPLETE|Not qualified for expanded tests|
|C22|INCOMPLETE|Only accepted tree fully tested|
|C23|INCOMPLETE|Not all experimental fallback cases|
|C24|INCOMPLETE|Experimental compatibility not established|
|C25|PASS|No integration|
