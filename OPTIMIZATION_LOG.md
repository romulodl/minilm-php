# Inference experiments

Fixed original 95b7c08eb8c676bae7af9dc18de61f9115ab0d91, also local branch minilm-original-95b7c08. Only untracked OPTIMIZATION.md, untouched. No prior log. Stage03 already blocked eight columns, fused bias, rejected flat/binary and packed blocks. Apple M4 arm64 Darwin 24.6, Herd PHP 8.4.23 NTS. Initial Composer commands lacked vendor and then weights. Ran composer dump-autoload, composer download-model, composer convert-weights. all-minilm-l6-v2 weights.bin SHA256 2dede00453eceea79eada424e78bfb0781b6782325a848152ada78b1b3aa4aef. Disable Xdebug hooks for tracing JIT throughout.

```bash
export XDEBUG_MODE=off
composer test
composer benchmark
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
p tools/benchmark-inference.php
for i in {1..10}; do p tools/benchmark-inference.php --cold; done
```

Use same benchmark file in original checkout. Fixed literal inputs in tools/benchmark-inference.php. JSON lines: total ms, load ms, peak PHP bytes, batch 1/2/4 ms, serialized embedding SHA256. Steady excludes one warmup, cold fresh CLI load plus first workload, excluding interpreter/autoload startup. Ten runs, midpoint median, nearest rank p95 = max, throughput 7000/median ms. Original steady 582.436/586.778 ms, 12.02 sentences/s, 339423880 bytes. Cold 903.200/913.134, 7.75/s, load 246.163, 339423912 bytes. All hashes 3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57. Tests 87 pass, 4456 assertions, two absent optional Python fixtures skipped. Composer 16-token layer 20.16 ms, dense 18.85 ms, GELU .82, heads .31, residual norms .17. At 93.5% dense, doubling dense gives only 1.88x overall. Need >2.15x dense. Test multi-token tiles to reuse weights without changing summation order.

## Experiments

Scratch checkout, identical workload, 10 measured after warmup. All completed trials had the original hash. First sweep invalid: PHP file_update_protection prevented JIT on freshly written files (4x4 5108 ms, 3x4 5407, timed out during 3x3). Repeated with aged timestamps. Wait at least three seconds after writing PHP before timing.

Median ms for foreach tiles, height x width, one-token tail, weight rows outermost. Each input value is reused across columns, each weight across tokens. Rejected smaller blocks and excessive unrolling:

```
2x4 480   2x6 450   2x8 419   2x16 399
3x3 485   3x4 437   3x5 413   3x6 380   3x7 381   3x8 356   3x12 342   3x16 331
4x3 489   4x4 433   4x5 412   4x6 380   4x8 346   4x12 331  4x16 318  4x24 329  4x32 363
5x4 480   5x5 449   5x8 383   5x16 358
6x2 620   6x8 355   6x16 328  7x8 397   8x8 363   8x16 349
```

Width 16, descending tile heights before single-row cleanup. Foreach: 42 304 ms, 642 287, 64 310, 43 316. Counted k loop: 42 290, 642 265, 643 258, 6432 278, 63 259, 65432 256, 543 262, 432 292. Chose 643 over 63 for short inputs (14.9 vs 19.7 ms batch one), and over 65432 to avoid two more generated loops for <1% difference. No runtime code generation. Regenerate with `php tools/generate-dense.php`. Original 8-wide fallback retained for small or irregular shapes. No changes to precision, reduction order, tokenizer, batching or API.

Integrated kernel alone: steady 253.226/254.873 ms, cold 628.022/635.750, load 251.059, peak unchanged. 87 tests passed, two optional skips. Then unpack F32 rows at byte offsets instead of building a full flat tensor and chunking. Steady essentially unchanged (+0.583 ms), cold -84.374 ms and peak -9,781,160 bytes. Kept. 87 tests passed before adding regression coverage, then 88 passed, 4478 assertions, same two skips. 25 published similarities max absolute error 4.9e-5. Generator rerun SHA1 06918ede6088dcf1ade30c8446a134803b8e1c5a both times.

## Full comparisons

Each row 10 steady and 10 cold runs. Times median/p95 ms. Peak PHP allocation, not RSS. Tokens 4 | 9,6 | 6,9,8,33. All outputs identical to original SHA256.

| Run | Steady | sentences/s | Cold | cold sentences/s | load | peak bytes steady | median batch ms 1/2/4 |
|---|---|---:|---|---:|---:|---:|---|
| Original | 582.436/586.778 | 12.02 | 903.200/913.134 | 7.75 | 246.163 | 339423880 | 31.655/116.218/434.545 |
| Final | 253.809/256.534 | 27.58 | 543.648/547.498 | 12.88 | 168.026 | 329642720 | 14.692/49.338/188.753 |
| Original repeat | 597.209/602.412 | 11.72 | 919.702/926.166 | 7.61 | 253.306 | 339423464 | 32.485/119.175/444.303 |
| Final repeat | 256.522/262.763 | 27.29 | 548.259/561.044 | 12.77 | 171.526 | 329642720 | 14.835/49.975/191.936 |

Original/final and 100*(1-final/original): steady 2.295x, 56.42%, repeat 2.328x, 57.05%. Cold 1.661x, 39.81%, repeat 1.677x. Without JIT (`php -d memory_limit=1G tools/benchmark-inference.php`, same XDEBUG_MODE=off) 6047.393/6061.357 to 4189.480/4197.823 ms, 1.44x. Neither cold nor interpreter-only reaches 2x.

Profiled separate scratch copies by wrapping Tokenizer::encode, Operations::matmulTransposed, Operations::layerNorm, Attention::forward and FeedForward::forward in hrtime(true) entry and finally exit timers, summing by method per workload. Ten steady medians ms respectively .104 to .091, 569.061 to 221.419, 2.783 to 2.751, 202.412 to 86.919, 400.256 to 168.340. Inclusive, overlapping. Instrumented totals 605.212 to 257.862. Matrix share 94% to 86%. A further 1.45x matrix speedup would bring overall speedup to about 3x, 2.7x to about 5x. No evidence the wider PHP tiles can do this. Composer benchmark (diagnostic best-of-three only): layer 20.16 to 9.27 ms, heads .31 to .33, GELU .82 to .87, residual norms .17 to .17. No isolated attention or GELU improvement claimed.

For side-by-side reproduction from the modified root, after the model setup above:

```bash
base=$(mktemp -d)
git archive 95b7c08eb8c676bae7af9dc18de61f9115ab0d91 src composer.json | tar -x -C "$base"
mkdir "$base/tools"
cp tools/benchmark-inference.php "$base/tools/"
ln -s "$PWD/models" "$base/models"
(cd "$base" && composer dump-autoload)
sleep 3
suite(){ p tools/benchmark-inference.php; for i in {1..10}; do p tools/benchmark-inference.php --cold; done; }
for round in 1 2; do (cd "$base" && suite); suite; done
```

Use the function p and export above. Composer tests and tensor benchmarks use full checkouts. The untracked user file OPTIMIZATION.md was left intact.

## Round 1 handoff

Both comparisons ran on the same M4 Mac mini. This summary records the runs above, not new measurements.

| Metric | Original | Round 1 | Change |
|---|---:|---:|---:|
| Steady median | 582.436 ms | 253.809 ms | −56.42% |
| Steady p95 | 586.778 ms | 256.534 ms | −56.28% |
| Throughput | 12.02/s | 27.58/s | +129.48% |
| Peak PHP allocation | 339,423,880 B | 329,642,720 B | −2.88% |
| Cold median | 903.200 ms | 543.648 ms | −39.81% |
| Cold p95 | 913.134 ms | 547.498 ms | −40.04% |
| Model load | 246.163 ms | 168.026 ms | −31.74% |

The repeat confirmed 2.328× steady speedup. Cold start and interpreter-only inference remain below 2×. All measured workloads produced identical embedding hashes. Tests: 88 passed, 0 failed, 2 optional fixtures missing.

Round 2 target: 3× the original steady throughput, equivalent to 194.145 ms per workload or less on the first comparison. That requires another 23.5% reduction from round 1. See [the follow-up prompt](OPTIMIZATION_FOLLOWUP.md).

## Round 2: 3× target INCOMPLETE

### Baselines and controls

HEAD stayed at `95b7c08eb8c676bae7af9dc18de61f9115ab0d91`. Round 1 had three modified files and six untracked files, including its generator, generated PHP and benchmark. Before editing I saved all tracked and nonignored untracked files on local branch `minilm-round1-snapshot`, commit `26434da56f2428aebfbf813ca9af0aae5f2c013a`, using a separate index. The main index and branch did not move. [Portable round 1 patch](docs/benchmarks/round1.patch) reconstructs the implementation and tests from the original plus regeneration. Round 1 DenseKernel SHA256 `f32c7711a349d985fbbcddc5d2a31090e9ad403a5c85103c714af00b4993a100`.

Same M4, Darwin 24.6 arm64, Herd PHP 8.4.23 NTS, Xdebug 3.5.3 with `XDEBUG_MODE=off`. CLI OPcache reported enabled, on, kind 5, opt level 4, 128 MiB tracing buffer. All copies used the same model directory. SHA256 `2dede00453eceea79eada424e78bfb0781b6782325a848152ada78b1b3aa4aef` for weights.bin and `066bdd58df331b87d0dc94e2894651b10cb749a4019164d6bce67fbb18f02ed8` for the unchanged benchmark. Waited at least three seconds after PHP writes. No concurrent timed workloads. One discarded setup invocation found a nested model symlink in the snapshot and failed before inference. Linked the actual model directory instead.

Pre-edit `composer test`: 88 passed, 0 failed, 2 skipped, 4478 assertions. `composer benchmark`: JIT on, layer 8.98 ms. The two pre-edit comparisons below use fresh copies, not historical numbers. As in round 1, times are midpoint median / nearest-rank p95 in ms, one warmup then ten whole workloads, and separately ten fresh CLI loads plus first workloads. With ten samples p95 is the maximum. Peak is max PHP bytes, not RSS. Load is median over cold processes. All three batch calls include tokenization through normalization, with no answer cache. Throughput = 7000 / median.

| Pre-edit run | Steady | sentences/s | Cold | sentences/s cold | Load | Peak steady | Batch 1/2/4 steady |
|---|---:|---:|---:|---:|---:|---:|---:|
| orig1 | 585.796/590.181 | 11.95 | 909.326/917.105 | 7.70 | 249.922 | 339424136 | 31.620/117.057/436.307 |
| r11 | 251.576/255.381 | 27.83 | 539.152/544.013 | 12.98 | 168.022 | 329642888 | 14.497/49.065/187.299 |
| orig2 | 594.724/626.460 | 11.77 | 922.919/975.246 | 7.58 | 256.183 | 339424120 | 32.289/118.999/442.527 |
| r12 | 258.004/261.243 | 27.13 | 553.771/763.216 | 12.64 | 170.858 | 329642880 | 14.977/50.263/192.258 |

### Where time went

Separate scratch copies wrapped the listed methods in `hrtime(true)` entry and `finally` exit timers. Reset counters before each full workload. Grouped `Operations::linear` by input/output dimensions. These are inclusive medians over ten workloads, so don't add them together. Percentages compare round 2 with the original instrumented copy.

| Method or stage, ms | Original | Round 1 | Round 2 | Change |
|---|---:|---:|---:|---:|
| Full instrumented workload | 605.030 | 256.324 | 236.621 | -60.9% |
| Tokenizer encode | .101 | .089 | .092 | -8.6% |
| Embedding forward | 1.060 | 1.084 | 1.228 | +15.8% |
| matmulTransposed | 568.567 | 219.691 | 204.824 | -64.0% |
| 384 to 384 | 188.271 | 72.893 | 67.894 | -63.9% |
| 384 to 1536 | 187.873 | 72.217 | 66.765 | -64.5% |
| 1536 to 384 | 186.002 | 68.287 | 63.804 | -65.7% |
| Attention forward | 201.906 | 86.675 | 82.143 | -59.3% |
| FeedForward forward | 400.370 | 167.161 | 151.769 | -62.1% |
| GELU | 23.608 | 23.864 | 18.667 | -20.9% |
| LayerNorm | 2.831 | 2.846 | 2.978 | +5.2% |
| Mean pooling | .079 | .081 | .082 | +3.4% |
| Normalize | .020 | .018 | .019 | -2.3% |

**Estimates used for the experiments.** For each group, estimated time = 256.324 minus the affected ms plus those ms divided by the proposed speedup. Before the kernel and layout trials, a 1.5× gain across the 213.4 ms of projections implied 185.2 ms total. Even doubling just one direction saved at most 36.4 ms. The shared-projection trials could only affect the last two batches. Making their projections 20% faster would save about 34 ms, with no single-sentence win. Removing *all* GELU would save 23.9 ms, all non-projection attention at most 13.8 ms, and all adds plus LayerNorm 4.6 ms. The latter experiments were for incremental gains or memory, not independent routes to 3×.

### Trials and decisions

Each trial below measured ten complete steady workloads after warmup. Ratios are **orig1 / trial** and **r11 / trial**, not microbenchmark speedups. Cold numbers, where shown, are ten-process medians. The raw data also includes p95 inputs, per-batch times, peak bytes and load times. Small differences are not conclusive: an unchanged late round 1 control, `check`, took 261.208 ms. All completed seven-input trials, including the slow ones, matched the original full embedding SHA256 `3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57`.

| Trial | Steady ms | vs original | vs R1 | Cold ms | Hypothesis, change and decision |
|---|---:|---:|---:|---:|---|
| chain | 250.565 | 2.329 | 1.004 | | Load bias once per column across tokens. Kept in later generators, no separate win claimed. |
| fixed | 249.853 | 2.345 | 1.007 | | Split loops with literal 384/1536 bounds. Rejected duplicated code for less than 1%. |
| balance | 243.248 | 2.408 | 1.034 | | Reuse weights across 9 or 8 tokens at 12 columns for divisible widths, 16 for smaller heights. Promising but multiple sweeps, 275.901 p95. Try separate methods instead. |
| push | 253.457 | 2.311 | .993 | | Replace indexed writes with array_push per tile. Rejected. |
| flat | 4514.789 | .130 | .056 | 4857.19 | Decode 16 whole rows per array, variable stride. Interpreter-scale slowdown despite JIT on. Rejected. |
| stride | 268.571 | 2.181 | .937 | | Constant 384/1536 offsets recovered most of that loss but still slower. Rejected. |
| panel | 243.993 | 2.401 | 1.031 | 560.83 | Interleave 16 outputs at each k. Saved memory but load increased to 268.2 ms. Rejected. |
| pack | 291.928 | 2.007 | .862 | 894.77 | Keep transposed 16-element subarrays, constant indices. More indirection, 285.53 MB and slow cold start. Rejected. |
| pre | 4045.661 | .145 | .062 | | Hoist all 16 weight fetches ahead of arithmetic to group guards. Interpreter-scale slowdown. Rejected. |
| pair | 3858.958 | .152 | .065 | | Two consecutive k terms in one ordered expression to reduce partial sum stores, 6×8. Large trace slow, even though batch one was fast. Rejected. |
| pair4 | 264.557 | 2.214 | .951 | | Cap paired kernel at four tokens to reduce live locals. Batch one 13.510 ms but larger batches lost. Rejected. |
| batch | 255.947 | 2.289 | .983 | 542.10 | Share Q/K/V, output and FFN projections with R1 tiles. No gain. |
| batbal | 249.720 | 2.346 | 1.007 | 574.35 | Batch plus balance. Slower than balance alone. Rejected. |
| solo8 / batch8 | 253.910 / 245.079 | 2.307 / 2.390 | .991 / 1.027 | | Eight-token reuse with 12-column tiles for all heights. Batch four improved to 177.695 but batch two regressed to 52.132 ms. Rejected. |
| gelu / gelubatch | 251.703 / 246.004 | 2.327 / 2.381 | .999 / 1.023 | 542.94 solo | Move table lookup out of the element loop and inline the identical polynomial. Retest on better kernel. |
| block / mult | 252.419 / 243.953 | 2.321 / 2.401 | .997 / 1.031 | 509.49 / 496.30 | Token tiles outermost, one method per height, append output rows locally. Less cold work. Batch helped overall but batch two still 50.437 ms. Keep loop order for further testing. |
| fusion | 262.761 | 2.229 | .957 | 557.62 | Fold scaling into unmasked softmax and take V columns directly. Peak 329.71 MB, no gain. Rejected. |
| norm | 261.733 | 2.238 | .961 | 560.48 | Add residual one row at a time during normalization. Only 29 KB saved, no speed win. Rejected. |
| tail | 253.627 | 2.310 | .992 | 530.58 | Avoid one-row cleanup with 6/4/3/2 heights, columns outermost. Cold improved, steady did not. Keep tail rule only. |
| both / trim | 246.708 / 247.204 | 2.374 / 2.370 | 1.020 / 1.018 | 526.22 / 524.87 | Tail plus inline GELU with / without attention fusion. Drop fusion for equivalent speed and less code. |
| smart / smart2 | 236.390 / 235.510 | 2.478 / 2.487 | 1.064 / 1.068 | 496.60 | Add 9×12 tiles for multiples of three to mult, with inline GELU. Check without batching. |
| solo | 235.021 | 2.493 | 1.070 | 497.08 | Same schedule without sharing projections. Equivalent or faster, so discard batch machinery. |
| kernel | 237.461 | 2.467 | 1.059 | 493.91 | Guard widths, enable the two-row tile, no activation change. Keep. |
| helper / inl | 237.887 / 233.936 | 2.462 / 2.504 | 1.058 / 1.075 | | Shared polynomial helper vs inline with kernel. GELU .81 vs .71 ms per benchmark layer. Keep inline with scalar parity tests. |
| release | 237.715 | 2.464 | 1.058 | 492.44 | Helper plus releasing old states in forward, still collect all for hiddenStates. Peak 327.60 MB vs helper 329.64 MB. Keep release with inline GELU. |

Stage03 packed eight entire rows for a single-token kernel. Here each weight served several tokens. `flat`/`stride` unpacked directly into groups of 16, while `panel`/`pack` transposed each group at load with `array_map(null, ...$rows)`, optionally merging the resulting rows. No packing was free or persisted between processes. Flat and panel trials peaked at 248.37 MB instead of 329.64 MB, but needed a different internal weight representation. These scratch-only layouts were not general Matrix implementations. Trace exit data showed many accumulator values without assigned FP registers. The abrupt slowdowns are consistent with tracing limits, not proof of a specific JIT failure.

Batch trials grouped at most 64 real tokens, embedded each sequence separately to restart positions and respect type ids, split Q/K/V before attention and split states again for pooling in input order. Single sequences kept their original mask path. With the best schedule, steady batch medians were 14.236/46.622/175.361 ms shared versus 13.980/46.651/174.382 independent. No meaningful benefit justified a second encoder path.

One early `smart` length diagnostic passed at 64 tokens, then warned about index 32 at 128. The attention value product has 32 outputs, divisible by 16 but not 12. Aborted the invalid run, did not score it, and added a width guard and exact tests for 32, 48 and 96 outputs. Only the corrected runs count below.

### Interpreter regression and fix

The first integrated candidate used the tall tiles everywhere. The two JIT comparisons `base1/prior1/final1` and `base2/prior2/final2` measured 608.294/260.521/235.500 and 610.872/260.740/235.473 ms steady, 936.973/558.762/494.623 and 944.009/558.554/493.625 cold. That's 2.583× and 2.594× over the original and 1.106× and 1.107× over R1. But without JIT (`r2-off`), this candidate **lost 9.7%** against R1. Isolated interpreter-only layer times for 4/6/8/9/16/33 tokens were 37.30/53.34/85.24/83.63/145.37/302.85 ms in R1 vs 36.64/51.69/87.58/96.84/190.10/374.95 in round 2. Smaller heights worked fine. The maximum opportunity from recovering that interpreter loss was about 409 ms, with no expected JIT gain.

Kept a one-time JIT status check in the generator. If OPcache isn't available, the status API is restricted or JIT is off, use 6/4/3/2 rows × 16 outputs. Otherwise allow 8/9 rows × 12 outputs where the width permits. The interpreter recovered 450.4 ms. Repeated all comparisons after the change.

| No JIT, 10 steady samples only | Median/p95 ms | Sentences/s | Load once ms | Peak bytes | Batch 1/2/4 ms |
|---|---:|---:|---:|---:|---:|
| orig-off | 6104.269/6130.024 | 1.15 | 257.134 | 339878720 | 327.155/1219.469/4555.922 |
| r1-off | 4221.549/4292.073 | 1.66 | 174.206 | 330245160 | 230.524/828.901/3161.048 |
| r2-off, rejected | 4630.364/4662.318 | 1.51 | 170.337 | 328243160 | 224.858/889.778/3512.142 |
| final-off | 4179.982/4194.445 | 1.67 | 183.591 | 328244448 | 228.017/829.925/3122.567 |

Interpreter-only speedup 1.460× over original, 1.010× over R1. No change to the benchmark, model or public signatures. Neither packing nor cross-sentence batching shipped.

### Final paired comparisons

Each letter is a new, serial measurement of the original revision, R1 snapshot and final code, in that order. `base` always means the original. No diagnostic, scratch trial or profile contributes to the score. **The target was missed in both comparisons.** The original also ran slower late in the session than in the historical comparisons. Both sets of ratios are below.

| Steady, run | Median/p95 ms | Sentences/s | Load once ms | Peak bytes | Batch 1/2/4 ms |
|---|---:|---:|---:|---:|---:|
| baseA | 611.114/615.058 | 11.45 | 255.512 | 339424136 | 33.205/122.028/455.317 |
| priorA | 261.451/264.477 | 26.77 | 178.641 | 329642888 | 15.302/50.972/194.469 |
| lastA | 236.160/240.779 | 29.64 | 172.211 | 327599176 | 13.854/46.811/175.604 |
| baseB | 610.784/612.503 | 11.46 | 260.028 | 339424136 | 33.169/122.325/455.280 |
| priorB | 260.630/272.643 | 26.86 | 177.379 | 329642888 | 15.008/50.818/195.041 |
| lastB | 237.264/242.399 | 29.50 | 182.988 | 327599176 | 13.936/46.936/176.130 |

| Cold, run | Median/p95 ms | Sentences/s | Load median ms | Peak bytes | Batch 1/2/4 ms |
|---|---:|---:|---:|---:|---:|
| baseA | 942.414/944.828 | 7.43 | 260.999 | 339424168 | 74.766/147.894/457.022 |
| priorA | 562.197/565.562 | 12.45 | 175.511 | 329642888 | 68.349/101.508/215.317 |
| lastA | 493.766/503.342 | 14.18 | 175.143 | 327599176 | 57.791/76.772/182.932 |
| baseB | 947.762/958.990 | 7.39 | 265.186 | 339424168 | 75.239/148.083/458.051 |
| priorB | 558.165/589.954 | 12.54 | 176.266 | 329642888 | 67.484/100.899/215.346 |
| lastB | 495.330/503.768 | 14.13 | 176.928 | 327599176 | 58.100/77.022/183.929 |

Speedup = reference / final. Time saved = 100 × (1 − final / reference).

| Reference | A steady, time saved | B steady, time saved | Cold A / B |
|---|---:|---:|---:|
| Fresh original | 2.588×, 61.36% | 2.574×, 61.15% | 1.909× / 1.913× |
| Historical original 582.436 / 597.209 | 2.466×, 59.45% | 2.517×, 60.27% | 1.829× / 1.857× |
| Fresh R1 | 1.107×, 9.67% | 1.0985×, 8.97% | 1.139× / 1.127× |
| Historical R1 253.809 / 256.522 | 1.075×, 6.95% | 1.081×, 7.51% | 1.101× / 1.107× |

Against the fresh original, steady p95 fell 60.85% / 60.42%, throughput rose 158.77% / 157.43% and peak fell 3.48%. Cold median fell 47.61% / 47.74%, p95 fell 46.73% / 47.47%, and median load fell 32.90% / 33.28%. Against fresh R1, peak fell 0.62% and cold median fell 12.17% / 11.26%. Load was essentially unchanged vs fresh R1, down 0.21% and up 0.38%. It was slower than historical R1's 168.026 / 171.526 ms. No loader speedup claimed this round.

### Separate length checks

One sentence at a time, `word ` repeated N−2 times plus [CLS] and [SEP]. One model per version, one warmup and ten full `embed()` calls per length in ascending order. The peak is cumulative for that process. Median/p95 in ms, with throughput and memory listed in original/R1/final order. Load once: 263.066 / 178.156 / 174.071 ms.

| Tokens | Original | R1 | Final | Sentences/s | Peak bytes |
|---|---:|---:|---:|---:|---:|
| 64 | 521.197/543.975 | 231.660/257.252 | 212.524/237.182 | 1.92/4.32/4.71 | 339423480/334534392/330681200 |
| 128 | 1082.390/1095.261 | 491.920/494.225 | 441.788/443.254 | .92/2.03/2.26 | 345016936/344951416/337037896 |
| 256 | 2335.311/2352.301 | 1099.801/1104.664 | 1017.323/1025.861 | .43/.91/.98 | 367348072/367217016/351375176 |

SHA256 of serialized embeddings matched the original at every measured length:

```
 64 aa629d564932ba6246c0e6841e1fe85630b942220c16a82a24e4a1ee981c48ed
128 3a60b88f8502fc67873896b47a7dcdfb4dba5f58ee2446fe931627179c2374b6
256 56edea9d4dff200d2c3e94237640fe7bb3929b3c3c8d147305de4dd536146493
```

[Raw samples](docs/benchmarks/round2.jsonl) contain 102 sets of ten. Each JSON line prepends the run name to the original output: `[run,total_ms,load_ms,peak_bytes,batch1_ms,batch2_ms,batch4_ms,sha256]`. Cold run names end in `-cold`. Profiles append the timer map. `profile0/1/2/3` denote original, R1, integrated before interpreter fix, and final. Length runs replace batch fields with `[tokens,0,0]`; `orig`, `r1`, `r2`, `last` use the same version order. The early `smart-64` is diagnostic only. Checked all 1020 records against the corresponding original hash.

### Verification, files and remaining limit

- `composer test`: 90 passed, 0 failed, 2 skipped, 5335 assertions. The optional Python fixtures `tests/fixtures/reference-embeddings.json` and `tests/fixtures/tokenizer-reference.json` were absent. No Python embedding or tokenizer parity claim. `composer accuracy`: 25/25 published scores identical to four decimals, max absolute error 4.9e-5, mean 2.0e-5. The published accuracy result did not change. The dense tests also passed without JIT, 100 assertions.
- `composer benchmark`: one layer 8.98 to 8.11 ms, GELU .84 to .68, heads .31 to .34, residual norms .16 to .16 total. Best of three diagnostics only. All measurements used PHP 8.4.23. Other supported PHP versions were not measured.
- `tools/generate-dense.php` emits `src/Tensor/DenseKernel.php`. Two regenerations produced SHA256 `2060320b34572430f66a3ecfb18beb7e1e2427aab63f89c00b9e4b1f8e664f9c`. `src/Tensor/Operations.php` dispatches two-row inputs too. `src/Tensor/Activation.php` inlines the existing polynomial with the original coefficients, order and saturation behavior. `src/Layers/Encoder.php` drops prior states during forward. Added exact regression tests in `tests/Tensor/OperationsTest.php` and `tests/Tensor/ActivationTest.php`. R1's `ModelLoader.php` and benchmark were left intact. No public signature or model-format changes.
- The final profile still spent 204.824 of 236.621 ms in matrix products, 86.6%. **Matrix products alone exceed 194.145 ms.** Holding other work at 31.797 ms requires cutting products to 162.348 ms, another 1.262× matrix speedup. This round cut them by 6.8%. More live values, paired reductions and alternate layouts either slowed execution or moved substantial work into load. Shared projections did not beat the same schedule on independent sentences. Eliminating all GELU or all non-matrix work cannot close the gap. This is a measured limit of the tested scalar PHP designs, not a mathematical impossibility result. A new way to reduce array checks and accumulator spills without losing JIT compilation, or a PHP JIT that can vectorize independent dot products while preserving reduction order, would justify another attempt. A native SIMD kernel would require explicit approval.

### Reproduce from this working tree

Use the model setup at the top of this log, then run in Bash. The portable patch avoids reliance on a local branch. `git archive` omits tests, so extract the one R1 test file it changes explicitly. Verified that the patch plus regeneration produces the snapshot's source and tests.

```bash
set -e
export XDEBUG_MODE=off
root=$PWD
rev=95b7c08eb8c676bae7af9dc18de61f9115ab0d91
d=$(mktemp -d)
for v in base prior; do
    mkdir "$d/$v"
    git archive "$rev" src composer.json | tar -x -C "$d/$v"
    ln -s "$root/models" "$d/$v/models"
done
mkdir "$d/base/tools"; cp tools/benchmark-inference.php "$d/base/tools/"
mkdir -p "$d/prior/tests/Tensor"
git show "$rev:tests/Tensor/OperationsTest.php" > "$d/prior/tests/Tensor/OperationsTest.php"
(cd "$d/prior" && git apply "$root/docs/benchmarks/round1.patch" && php tools/generate-dense.php)
for dir in "$d/base" "$d/prior" "$root"; do (cd "$dir" && composer dump-autoload); done
php tools/generate-dense.php
shasum -a 256 models/all-minilm-l6-v2/weights.bin tools/benchmark-inference.php src/Tensor/DenseKernel.php
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
sleep 3
p -r 'var_dump(opcache_get_status(false)["jit"]);'
composer test
composer benchmark
composer accuracy
php -d memory_limit=1G tests/run.php Dense
suite(){
    p tools/benchmark-inference.php > "$d/$1.jsonl"
    for i in {1..10}; do p tools/benchmark-inference.php --cold; done > "$d/$1-cold.jsonl"
}
for i in A B; do
    (cd "$d/base" && suite base$i)
    (cd "$d/prior" && suite prior$i)
    suite last$i
done
for dir in "$d/base" "$d/prior" "$root"; do
    (cd "$dir" && php -d memory_limit=1G tools/benchmark-inference.php)
    (cd "$dir" && p -r '
        require "vendor/autoload.php";
        $t=hrtime(true); $m=MinilmPhp\Model\MiniLM::load(getcwd()."/models/all-minilm-l6-v2");
        $load=(hrtime(true)-$t)/1e6;
        foreach ([64,128,256] as $n) {
            $s=str_repeat("word ",$n-2);
            if ($m->tokenizer()->encode($s)->length()!==$n) throw new Exception("length");
            for ($i=0;$i<=10;++$i) {
                $t=hrtime(true); $r=$m->embed($s); $ms=(hrtime(true)-$t)/1e6;
                if ($i) echo json_encode([$ms,$load,memory_get_peak_usage(),$n,0,0,hash("sha256",serialize($r))]),PHP_EOL;
            }
        }')
done
```

## Round 3: 3× steady target met

The two final comparisons measured **3.401× and 3.383×** vs fresh originals, **3.264× and 3.318×** vs the historical originals. Both medians and both p95s were below 194.145 ms. This result applies to the fixed seven-input steady workload on this M4 with tracing JIT.

### Starting point and measurement

`main` and HEAD stayed at `95b7c08eb8c676bae7af9dc18de61f9115ab0d91`. Before changing PHP I saved all 87 tracked and nonignored untracked files on `minilm-round2-snapshot`, commit `2920816e63a37f5bbbbdb6d8f7f4266d6cdf18b9`. I used a separate `GIT_INDEX_FILE`, checked out that index into scratch space, and compared the file list, bytes and executable bits with the working tree. The main index checksum did not change. This includes the generated kernel, tools, tests, instructions, log, R1 patch and R2 samples. Ignored weights stayed in place. [R2 patch](docs/benchmarks/round2.patch) applies **after** the R1 patch. Verified both reconstructions against their snapshots, including regenerated kernels. R1 remains `26434da56f2428aebfbf813ca9af0aae5f2c013a`.

Apple M4, Darwin 24.6 arm64, Herd PHP 8.4.23 NTS, Xdebug 3.5.3 with `XDEBUG_MODE=off`. OPcache reported JIT enabled and on, kind 5, opt level 4, flags 6, 128 MiB buffer. Debug mask 0 for timings. All copies read the same all-MiniLM-L6-v2 weights. SHA256 `2dede00453eceea79eada424e78bfb0781b6782325a848152ada78b1b3aa4aef` for weights.bin, `066bdd58df331b87d0dc94e2894651b10cb749a4019164d6bce67fbb18f02ed8` for the unchanged inference benchmark. Pre-edit Composer checks: 90 passed, 0 failed, 2 skipped, 5,335 assertions. Layer diagnostic 7.76 ms. All 25 similarities matched to four decimals.

Serial timings, at least three seconds after PHP writes. Each full comparison below including scratch trials used the seven original sentences in batches 1/2/4, one warmup then ten whole workloads, and ten separate fresh processes for load plus first workload. Median is the midpoint, p95 the nearest rank, here the maximum. Throughput is 7000 / median ms. Peak is maximum PHP allocation in bytes, not RSS. Cold time excludes interpreter and autoloader startup. Hashing follows the timer. Instrumentation and length and interpreter checks are separate.

| Before edits | Steady median/p95 ms | Sentences/s | Cold median/p95 ms | Cold /s | Cold load ms | Peak steady | Steady batches ms |
|---|---:|---:|---:|---:|---:|---:|---:|
| pre-base | 588.575/595.392 | 11.89 | 914.387/964.192 | 7.66 | 253.192 | 339424168 | 31.921/117.963/438.638 |
| pre-r1 | 258.713/264.557 | 27.06 | 546.585/585.942 | 12.81 | 170.019 | 329642976 | 14.911/50.024/193.656 |
| pre-r2 | 231.798/235.556 | 30.20 | 487.230/495.984 | 14.37 | 172.112 | 327599248 | 13.775/45.710/171.974 |

### Kernel budget and JIT evidence

The R2 profile spent 201.386 of 232.663 ms in products, 86.6%. Holding the other 31.277 ms fixed leaves 162.868 ms for products at 194.145 ms total. That needs approximately 1.2365× faster products. The pre-base median divided by three gives 196.192 ms, a less demanding threshold. The three dense directions took 66.764, 65.672 and 62.699 ms. Even doubling just one cannot save the required 38.518 ms. For the scheduling, layout and ordered unrolling trials the affected budget was 195.135 ms. A 1.25× projection gain projects to 193.636 ms total, a 1.5× gain to 167.618 ms. Removing all that work would leave 37.528 ms. After `test-init6`, the profile measured 188.750 ms in products of 221.286 total. At that point 1.168× faster products would suffice.

`opcache.jit_debug=1` produced no disassembly on this build. A separate perf dump probe failed at `mprotect` and terminated before scoring. I used trace starts, stops, exits, register allocation and codegen IR instead. [PHP 8.4 debug flags](https://github.com/php/php-src/blob/PHP-8.4/ext/opcache/jit/zend_jit.h). Counts below describe static loop IR, not sampled hardware instructions, dynamic misses or calls taken.

* R2 nine-row trace 73 at DenseKernel.php:99 carried 108 double sums. Only the first three had FP registers at the loop header. 105 `ADD` results had `:store` annotations, five `MUL` operands had `:load`. The trace checked bounds and element types, computed one shared scaled index and added it to distinct array bases. It included branches for references and old-value cleanup. Eight reported exits at 152 led to the output code at line 230, then a side trace compiled. No evidence of repeated interpreter fallback in that inner loop.
* Loading the first weight before the activations and reading each activation at first use cut the annotated multiply reloads to two, but did not remove the accumulator stores. Converting both operands with `(float)` reduced annotated sum stores to 79 but introduced explicit loads before multiplies. It lost end to end. With interleaved list destructuring the 9- and 8-row loops repeatedly aborted with `JIT compilation error` and were blacklisted. The 6-row loop compiled. The nine-row diagnostic took 7.328 ms vs about 0.30 ms compiled for a 384 × 384 projection. A 9 × 6 two-term loop also failed without temporary resets. With resets it compiled, with 48 annotated sum stores for 108 additions. These are observations, not a diagnosis of a particular compiler bug.
* The final nine-row trace 74 at DenseTallKernel.php:59 had 324 scalar multiplies and 324 ordered adds for three k values, 108 annotated sum stores, no annotated multiply reloads and three scaled indices. It still had 190 guard nodes vs 64 for one k. Eight reported exits at 151 led to the cleanup loop at line 243. The six-row loop went from 93 stores per 96 adds to 91 per 288. The evidence favors fewer intermediate sum loads and stores, not removed bounds checks or SIMD.

### Controlled trials

All edits were in scratch copies until `candidate`. Ratios use pre-base, pre-r1 and pre-r2 divided by each steady median, in that order. Cold is median ms. Every complete trial matched the full seven-input hash. The table reports full workload measurements, not the small projection screens. Only the final paired runs decide the target.

| Trial | Steady median/p95 ms | vs original/R1/R2 | Cold | Change and decision |
|---|---:|---:|---:|---|
| stair | 228.142/230.205 | 2.580/1.134/1.016 | 479.438 | Read each activation on its first use in column zero. Keep schedule for later trials. |
| dual | 231.370/235.089 | 2.544/1.118/1.002 | 482.717 | Two weights at a time, no further gain. Drop. |
| expr | 232.810/264.567 | 2.528/1.111/0.996 | 487.899 | Assign operands inside the multiply. Worse p95. Drop. |
| half | 259.819/262.153 | 2.265/0.996/0.892 | 519.718 | Cap live activation group at five. Reloading weights cost more. Drop. |
| cast | 273.947/276.514 | 2.149/0.944/0.846 | 534.739 | Force float temporaries to avoid refcount paths. Slower. Drop. |
| seed | 233.796/236.287 | 2.517/1.107/0.991 | 492.188 | Initialize temporaries once before column loop. No gain. Drop. |
| kb128 | 275.112/281.697 | 2.139/0.940/0.843 | 549.094 | k slabs outermost within each token tile, carry the existing bias-first sums through output rows. Too many partial writes. Drop. |
| kb384 | 245.700/247.845 | 2.396/1.053/0.943 | 517.749 | Larger slabs, split only the 1536-wide inputs. Still slower. Drop. |
| actflat | 240.091/251.192 | 2.451/1.078/0.965 | 496.458 | Interleave tokens per k with `array_map(null, ...)`, flatten with `array_merge`. Extra index calculations. Drop. |
| actrows | 282.480/289.674 | 2.084/0.916/0.821 | 537.580 | Keep interleaved activation rows, index with literals. Extra indirection. Drop. |
| acteach | 288.987/298.427 | 2.037/0.895/0.802 | 548.782 | Iterate those rows with foreach. Slower. Drop. |
| guard | 236.457/241.129 | 2.489/1.094/0.980 | 493.109 | Reset operand temporaries at the top of each single-step iteration. No win alone. |
| short | 230.467/233.126 | 2.554/1.123/1.006 | 484.191 | First-use schedule plus two ordered terms, up to 6 × 8. Batch one 13.026 ms. Try taller blocks. |
| split | 231.663/233.535 | 2.541/1.117/1.001 | 482.105 | Separate `+=` statements instead of one left-associated expression. No advantage. Drop. |
| flip | 244.261/245.856 | 2.410/1.059/0.949 | 493.092 | Retain four weight pairs, stream token pairs across them. Batch one 16.289 ms. Drop. |
| test-hybrid | 226.268/228.848 | 2.601/1.143/1.024 | 481.265 | Use `short` only up to six rows, R2 above. Improve tall loops next. |
| test-init6 | 217.656/221.496 | 2.704/1.189/1.065 | 469.746 | Reset retained pairs at loop top, six weight pairs on tall tiles and token pairs on short tiles. Reprofile. |
| test-r2 | 233.892/236.099 | 2.516/1.106/0.991 | 489.925 | Unchanged control. |
| clear8 | 214.025/217.052 | 2.750/1.209/1.083 | 466.756 | Retain eight pairs on tall tiles now that the trace compiles. Continue. |
| clear12 | 213.656/218.249 | 2.755/1.211/1.085 | 475.062 | Restore 12 columns on tall tiles. Similar but higher cold cost. |
| clearX | 217.564/221.412 | 2.705/1.189/1.065 | 470.252 | Keep activation pairs instead of weight pairs at eight columns. Retest with full R2 widths. |
| depthX | 192.566/198.123 | 3.056/1.344/1.204 | 452.310 | Restore R2 tile shapes, first-use activation pairs. Keep shapes. |
| end12 | 185.840/189.868 | 3.167/1.392/1.247 | 444.271 | Move resets after the last multiply. Retain this placement. |
| endboth | 185.714/191.013 | 3.169/1.393/1.248 | 446.904 | Reset weight pairs too. No clear benefit. Drop extra resets. |
| end3b | 178.994/180.223 | 3.288/1.445/1.295 | 446.217 | Three ordered terms, reset activations only. Keep, reprofile and add general fallback. |
| end3u | 182.701/187.971 | 3.222/1.416/1.269 | 451.193 | Also clear weights and narrow short tiles to 12. Slower. Drop. |
| qkv62 | 177.194/183.177 | 3.322/1.460/1.308 | 465.741 | Six columns per projection, two terms. Cold and peak regress. Drop. |
| qkv43 | 176.611/183.811 | 3.333/1.465/1.312 | 458.308 | Four per projection, three terms. Extra kernel and cold penalty. Drop. |
| qkv63 | 835.519/841.929 | 0.704/0.310/0.277 | 1110.520 | Six per projection, three terms. `trace too long` on tall loops. Drop. |
| candidate | 175.990/180.455 | 3.344/1.470/1.317 | 443.608 | Add general inner tails and interpreter fallback. Integrate byte-identical generator and output. |

The new hypothesis for consecutive terms was to shorten operand lifetimes *before* increasing the number of terms. R2's paired code had slowed to interpreter speed. The identical arithmetic can compile or fail depending on the schedule. Moving resets from the beginning to the end in the two-term design reduced cleanup call sites in the nine-row IR from 40 to 4. Those include cold branches, not 36 calls saved per iteration. The extra third term saved 6.846 ms over `end12`. Four terms on an eight-column screen brought back 69 annotated multiply reloads. The smaller candidate screens also rejected unary arithmetic, per-load casting, `unset`, separate list unpacking and alternate index variables. None of these micro timings count toward the score.

Stage03 packed weight rows. R2 also tried transposing blocks at load and sharing projections between sentences. Here activation rearrangement was per token tile inside inference, never at conversion or load. `end3b` measured 146.499 ms in products of 178.612 total. Q/K/V accounted for approximately three quarters of the 48.347 ms square projections. A 1.25× improvement there could save about 7.25 ms, at most 36.26 ms if free. The QKV trials grouped references to six or four rows of each weight and corresponding biases at load. One activation served 18 or 12 outputs, written directly to separate Q, K and V rows within the same sentence. No masks, positions, head slices, pooling or sentence order changed. No conversion, disk packing or new format. Peak rose to 328550432 bytes and even the best cold median increased 12.091 ms vs `end3b`. The integrated kernel alone matched or beat the combined versions. No QKV machinery shipped.

### Cold first call

The first integrated comparison, retained as `first-*`, measured 611.307/261.327/234.995/179.320 ms steady for original/R1/R2/candidate in A and 611.521/261.294/234.497/177.360 in B. The candidate reached 3.409× and 3.448× vs the original but the first cold batch regressed from 57.916 to 62.300 ms and 57.537 to 61.207 ms vs R2. That suggested a 3.7 to 4.4 ms opportunity in the first call, no expected steady gain. The generated file had grown from 46,926 to 93,722 bytes. I tested whether smaller traces or loading fewer methods initially could recover this cost. Same denominators as above. All hashes matched.

| Trial | Steady median/p95 ms | vs original/R1/R2 | Cold ms | Cold batch 1/2 ms |
|---|---:|---:|---:|---:|
| cost-r2 | 225.460/228.083 | 2.611/1.147/1.028 | 472.212 | 56.260/73.560 |
| cost-candidate | 175.909/181.406 | 3.346/1.471/1.318 | 442.514 | 60.471/71.791 |
| cost-tails8 | 175.558/184.330 | 3.353/1.474/1.320 | 434.472 | 57.147/70.885 |
| cost-tails2 | 174.908/178.649 | 3.365/1.479/1.325 | 440.332 | 58.639/71.329 |
| cost-tails2x8 | 176.889/184.167 | 3.327/1.463/1.310 | 442.119 | 57.884/72.260 |
| cost-tailspill | 178.058/185.418 | 3.306/1.453/1.302 | 443.622 | 59.781/71.920 |
| lazy-r2 | 229.355/230.834 | 2.566/1.128/1.011 | 480.283 | 56.318/74.566 |
| lazy-candidate | 176.435/181.743 | 3.336/1.466/1.314 | 456.461 | 62.484/74.541 |
| lazy-tiny4 | 176.058/181.982 | 3.343/1.469/1.317 | 445.372 | 59.230/72.658 |
| lazy-lazy6 | 175.377/179.217 | 3.356/1.475/1.322 | 444.705 | 56.845/75.550 |
| lazy-lazy8 | 175.142/180.236 | 3.361/1.477/1.323 | 443.983 | 57.818/73.916 |

`tails8` halved output width up to height four. Interpreter-only layer cost rose from 37.14/49.51/65.54 ms for 4/5/7 tokens to 39.90/55.49/69.48. Rejected. `tails2` used two terms for these heights, `tails2x8` combined both cuts, and `tailspill`/`tiny4` kept single-step reductions below six/four rows. All cost steady short-query time or left much of the cold penalty. Rejected. `lazy6` and `lazy8` moved the taller methods into a second autoloaded class starting at height six or eight. Kept `lazy8`: the split follows the existing JIT-only 12-column rule, the interpreter never needs the second file and there is no second arithmetic strategy for short queries. Cold batch two includes the deferred compilation. The scored comparisons below repeat all four versions after this change.

### What changed and what remains

`tools/generate-dense.php` now emits a three-step loop followed by R2's single-step loop in `src/Tensor/DenseKernel.php` and `src/Tensor/DenseTallKernel.php`. The first loop runs with active JIT on PHP 8.4 or newer. Earlier releases or disabled, absent or restricted OPcache use the old arithmetic loop throughout. The first term always adds to the current sum, initially the bias. In particular `s = s + a*b + c*d + e*f` must not become `s += a*b + c*d + e*f`. PHP rounds the latter subtotal before adding it to `s`. Projection layouts, model files, APIs and benchmark inputs did not change.

I removed just the activation resets in a final scratch control. For a 9-row, 384 × 384 all-ones projection, the best of six calls was 5.903 ms without resets vs 0.224 ms with them. Without resets the trace log showed 64 JIT compilation errors across heights 9, 8, 6 and 4, followed by blacklisting. The same loops compiled with resets. This diagnostic explains why the otherwise redundant assignments are in the generator.

The following profile used separate copies, `hrtime(true)` on entry and in `finally`, reset counters per workload, and grouped `linear` by dimensions. Times are inclusive medians in ms over ten complete workloads. The rows overlap. Small changes outside products are not attributed to the kernel.

| Stage | Original | R1 | R2 | Final | vs original | vs R2 |
|---|---:|---:|---:|---:|---:|---:|
| Instrumented total | 600.766 | 257.056 | 232.663 | 178.454 | -70.3% | -23.3% |
| Tokenizer | 0.094 | 0.093 | 0.091 | 0.089 | -5.1% | -1.6% |
| Embedding | 1.051 | 1.110 | 1.213 | 1.162 | +10.6% | -4.2% |
| matmulTransposed | 564.249 | 220.220 | 201.386 | 146.498 | -74.0% | -27.3% |
| 384 × 384 | 186.947 | 73.047 | 66.764 | 48.049 | -74.3% | -28.0% |
| 384 × 1536 | 186.611 | 72.408 | 65.672 | 47.320 | -74.6% | -27.9% |
| 1536 × 384 | 184.852 | 68.584 | 62.699 | 44.460 | -75.9% | -29.1% |
| Attention | 200.641 | 86.891 | 80.419 | 61.960 | -69.1% | -23.0% |
| Softmax | 1.744 | 1.724 | 1.677 | 1.731 | -0.8% | +3.2% |
| Transpose | 0.707 | 0.719 | 0.710 | 0.713 | +0.9% | +0.4% |
| Feed-forward | 397.554 | 167.116 | 149.595 | 113.838 | -71.4% | -23.9% |
| GELU | 23.304 | 23.592 | 18.493 | 18.911 | -18.9% | +2.3% |
| Add | 1.736 | 1.785 | 1.823 | 1.844 | +6.2% | +1.1% |
| LayerNorm | 2.859 | 2.952 | 2.935 | 2.837 | -0.8% | -3.4% |
| Mean pooling | 0.079 | 0.082 | 0.079 | 0.081 | +3.5% | +3.1% |
| Normalize | 0.019 | 0.019 | 0.019 | 0.019 | -1.5% | +2.1% |

Matrix work fell 54.888 ms but still accounts for 82.1%. GELU takes another 10.6%. At fixed non-matrix cost, 5× the first historical baseline would require products below 84.53 ms, another 1.73×. Longer traces already hit compilation limits. Fewer guards or better register allocation in the JIT would be worth measuring next.

### Separate checks

`tests/Tensor/OperationsTest.php` adds an exact cancellation case at 2^53, all three inner remainders, mixed tile heights, and 32-output attention value products at 128 and 256 tokens. `composer test`: 92 passed, 0 failed, 2 skipped, 5,353 assertions. All four dense tests passed, 118 assertions per run, under the interpreter, restricted OPcache access, disabled `opcache_get_status` and JIT explicitly off. With JIT the tall class stayed unloaded for 4 × 48 and 9 × 32 products and loaded for 9 × 48. With JIT off it never loaded. `composer benchmark` measured 5.80 ms per 16-token layer vs 7.76 before, best-of-three diagnostic only. `composer accuracy` still matched 25/25 published similarities at four decimals, max absolute error 4.9e-5 and mean 2.0e-5. Neither `tests/fixtures/reference-embeddings.json` nor `tests/fixtures/tokenizer-reference.json` was present. No Python parity result. Only PHP 8.4.23 was measured. Two regenerations matched the `lazy8` scratch output byte for byte. DenseKernel SHA256 `5d6275417c2ef0ed66b33230a508bf12746d7a4e0a554b4929830e3842952a82`, DenseTallKernel `773465f6f29060eec898c6684a440618aa47bc8fc95e05f67a164cd238764af5`.

Interpreter only, CLI OPcache off and `opcache.jit=disable`, one warmup then ten workloads. The median fell 1.43% vs R2, with 23,968 more peak bytes. No 3× claim for this mode.

| Run | Median/p95 ms | Sentences/s | Load once ms | Peak bytes | Batch 1/2/4 ms |
|---|---:|---:|---:|---:|---:|
| base-off | 6092.395/6115.901 | 1.15 | 261.987 | 339878752 | 323.434/1211.375/4557.597 |
| r1-off | 4357.868/4364.642 | 1.61 | 177.052 | 330245240 | 237.181/856.256/3265.492 |
| r2-off | 4170.666/4186.132 | 1.68 | 175.053 | 328244520 | 227.728/827.848/3113.026 |
| final-off | 4111.096/4142.396 | 1.70 | 170.892 | 328268488 | 224.331/812.665/3072.559 |

One sentence per call, one warmup and ten measured calls per length. Median/p95 ms. Load once: 263.013 / 174.492 / 180.303 / 167.393 ms. Throughput and cumulative PHP peaks in original/R1/R2/final order.

| Tokens | Original | R1 | R2 | Final | Sentences/s | Peak bytes |
|---|---:|---:|---:|---:|---:|---:|
| 64 | 521.447/540.208 | 230.964/253.398 | 212.145/237.490 | 161.461/187.308 | 1.92/4.33/4.71/6.19 | 339423416/334534376/330681176/330778232 |
| 128 | 1082.867/1086.215 | 490.701/493.066 | 441.191/442.655 | 340.895/344.755 | 0.92/2.04/2.27/2.93 | 345016888/344951400/337037872/337038160 |
| 256 | 2340.314/2344.809 | 1101.384/1107.886 | 1014.277/1019.200 | 799.335/804.920 | 0.43/0.91/0.99/1.25 | 367348024/367217000/351375152/351375440 |

All four versions matched the original SHA256 of each serialized result:

```
  7 sentences  3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57
 64 tokens     aa629d564932ba6246c0e6841e1fe85630b942220c16a82a24e4a1ee981c48ed
128 tokens     3a60b88f8502fc67873896b47a7dcdfb4dba5f58ee2446fe931627179c2374b6
256 tokens     56edea9d4dff200d2c3e94237640fe7bb3929b3c3c8d147305de4dd536146493
```

### Final paired comparisons

Each letter is a new serial comparison of the original revision, R1, R2 and the final two-file kernel, in that order. Times in ms. Each batch cell gives the medians of the individual calls, not a partition of the total median. **Only the steady rows below count for the goal.**

| Steady run | Median/p95 | Sentences/s | Load once | Peak bytes | Batch 1/2/4 |
|---|---:|---:|---:|---:|---:|
| baseA | 606.858/643.227 | 11.53 | 256.883 | 339424168 | 32.949/121.289/452.239 |
| r1A | 259.335/264.455 | 26.99 | 176.791 | 329642976 | 15.015/50.589/193.724 |
| r2A | 235.534/237.769 | 29.72 | 175.118 | 327599248 | 13.880/46.635/174.826 |
| finalA | 178.444/183.416 | 39.23 | 181.981 | 327599360 | 11.135/34.927/132.520 |
| baseB | 608.912/612.149 | 11.50 | 261.005 | 339424168 | 33.173/121.817/453.485 |
| r1B | 263.060/273.210 | 26.61 | 175.555 | 329642976 | 15.188/50.941/195.353 |
| r2B | 235.618/239.662 | 29.71 | 173.913 | 327599248 | 13.897/46.655/174.789 |
| finalB | 180.010/189.659 | 38.89 | 175.821 | 327599360 | 11.160/34.851/133.477 |

| Cold run | Median/p95 | Sentences/s | Load median | Peak bytes | Batch 1/2/4 |
|---|---:|---:|---:|---:|---:|
| baseA-cold | 933.400/940.080 | 7.50 | 257.176 | 339424200 | 74.574/146.837/454.593 |
| r1A-cold | 556.684/564.158 | 12.57 | 174.216 | 329642976 | 67.580/100.830/213.995 |
| r2A-cold | 493.760/504.583 | 14.18 | 176.455 | 327599248 | 57.607/76.280/182.948 |
| finalA-cold | 450.337/460.957 | 15.54 | 175.769 | 327599360 | 58.145/75.042/142.084 |
| baseB-cold | 940.775/967.678 | 7.44 | 261.926 | 339424200 | 75.381/147.142/455.469 |
| r1B-cold | 559.099/578.904 | 12.52 | 177.152 | 329642976 | 67.094/100.695/215.139 |
| r2B-cold | 493.876/498.315 | 14.17 | 175.508 | 327599248 | 57.696/76.372/182.685 |
| finalB-cold | 449.605/463.398 | 15.57 | 174.494 | 327599360 | 58.375/75.031/142.333 |

Speedup = reference / final. Time saved = 100 × (1 − final / reference). Historical medians in the first column are steady. The fresh original was slower in both comparisons. Even against 582.436 ms, the slower final median clears the 3× ceiling by 14.135 ms.

| Reference | Steady A, time saved | Steady B, time saved | Cold A/B |
|---|---:|---:|---:|
| Fresh original | 3.401×, 70.60% | 3.383×, 70.44% | 2.073×/2.092× |
| Historical original 582.436/597.209 | 3.264×, 69.36% | 3.318×, 69.86% | 2.006×/2.046× |
| Fresh R1 | 1.453×, 31.19% | 1.461×, 31.57% | 1.236×/1.244× |
| Historical R1 253.809/256.522 | 1.422×, 29.69% | 1.425×, 29.83% | 1.207×/1.219× |
| Fresh R2 | 1.320×, 24.24% | 1.309×, 23.60% | 1.096×/1.098× |
| Historical R2 236.160/237.264 | 1.323×, 24.44% | 1.318×, 24.13% | 1.096×/1.102× |

Versus the fresh original, steady p95 fell 71.49%/69.02%, throughput rose 240.08%/238.27% and peak fell 3.48%. Cold median fell 51.75%/52.21%, cold p95 fell 50.97%/52.11% and median load fell 31.65%/33.38%. Versus fresh R2, every steady batch improved, cold median fell 8.79%/8.96% and peak increased by 112 bytes. The first batch after loading still cost 0.538/0.679 ms more. Median time from load start through that first call was 233.787/232.546 ms vs 234.037/233.419 ms for R2. The loader itself did not change. Interpreter-only speedup vs original was 1.482×.

[Raw data](docs/benchmarks/round3.jsonl) uses `[label,total_ms,load_ms,peak_bytes,batch1_ms,batch2_ms,batch4_ms,sha256]`. Profiles append the timer map. Length runs substitute `[tokens,0,0]` for batch fields. `first-*` denotes the first integrated series before splitting files, `cost-*` and `lazy-*` the cold experiments. `profile-init6` and `profile-end3b` are intermediate profiles. All 147 labels have ten samples. Verified all 1,320 seven-input hashes and 50 at each of the three lengths. R2 data remains byte-identical.

### Reproduce round 3

Run in Bash at the project root with the model setup at the top of this log. These commands do not require local snapshot branches. `git archive` excludes tests so extract the two files needed by the patches explicitly. Output files go to a fresh temporary directory.

```bash
set -eu
export XDEBUG_MODE=off
root=$PWD
rev=95b7c08eb8c676bae7af9dc18de61f9115ab0d91
d=$(mktemp -d)
for v in base r1 r2; do
    mkdir "$d/$v"
    git archive "$rev" src composer.json | tar -x -C "$d/$v"
    ln -s "$root/models" "$d/$v/models"
    if [ "$v" = base ]; then
        mkdir "$d/base/tools"
        cp tools/benchmark-inference.php "$d/base/tools/"
    else
        mkdir -p "$d/$v/tests/Tensor"
        for f in ActivationTest OperationsTest; do
            git show "$rev:tests/Tensor/$f.php" > "$d/$v/tests/Tensor/$f.php"
        done
        (cd "$d/$v"
         git apply "$root/docs/benchmarks/round1.patch"
         if [ "$v" = r2 ]; then git apply "$root/docs/benchmarks/round2.patch"; fi
         php tools/generate-dense.php)
    fi
    cmp tools/benchmark-inference.php "$d/$v/tools/benchmark-inference.php"
    (cd "$d/$v" && composer dump-autoload)
done
for i in 1 2; do
    php tools/generate-dense.php
    shasum -a 256 src/Tensor/Dense*Kernel.php > "$d/kernels$i"
done
cmp "$d/kernels1" "$d/kernels2"
composer dump-autoload
shasum -a 256 models/all-minilm-l6-v2/weights.bin tools/benchmark-inference.php \
    "$d"/r{1,2}/src/Tensor/DenseKernel.php src/Tensor/Dense*Kernel.php
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
sleep 3
p -r 'var_dump(PHP_VERSION,getenv("XDEBUG_MODE"),ini_get("opcache.jit_debug"),opcache_get_status(false)["jit"]);'
composer test
composer benchmark
composer accuracy
php -d memory_limit=1G tests/run.php Dense
p -d opcache.jit=off tests/run.php Dense
p -d opcache.restrict_api=/nonexistent tests/run.php Dense
p -d disable_functions=opcache_get_status tests/run.php Dense
suite(){
    p tools/benchmark-inference.php > "$d/$1.jsonl"
    for i in {1..10}; do p tools/benchmark-inference.php --cold; done > "$d/$1-cold.jsonl"
}
for pair in A B; do
    for v in base r1 r2; do (cd "$d/$v" && suite "$v$pair"); done
    suite "final$pair"
done
for v in base r1 r2 final; do
    dir="$d/$v"; if [ "$v" = final ]; then dir=$root; fi
    (cd "$dir"
     php -d memory_limit=1G tools/benchmark-inference.php > "$d/$v-off.jsonl"
     p -r '
        require "vendor/autoload.php";
        $t=hrtime(true); $m=MinilmPhp\Model\MiniLM::load(getcwd()."/models/all-minilm-l6-v2");
        $load=(hrtime(true)-$t)/1e6;
        foreach ([64,128,256] as $n) {
            $s=str_repeat("word ",$n-2);
            if ($m->tokenizer()->encode($s)->length()!==$n) throw new Exception("length");
            for ($i=0;$i<=10;++$i) {
                $t=hrtime(true); $r=$m->embed($s); $ms=(hrtime(true)-$t)/1e6;
                if ($i) echo json_encode([$ms,$load,memory_get_peak_usage(),$n,0,0,hash("sha256",serialize($r))]),PHP_EOL;
            }
        }' > "$d/$v-long.jsonl")
done
# Separate diagnostic only. Use 0x8003f001 for codegen IR instead.
(cd "$d/r2" && p -d opcache.jit_debug=0x4003f001 tools/benchmark-inference.php --cold > /dev/null 2> "$d/r2.ir")
p -d opcache.jit_debug=0x4003f001 tools/benchmark-inference.php --cold > /dev/null 2> "$d/final.ir"
echo "$d"
```

## Round 4: 4× steady target INCOMPLETE

### Handoff and controls

HEAD and `main` stayed at `95b7c08eb8c676bae7af9dc18de61f9115ab0d91`. Before editing I used a separate `GIT_INDEX_FILE`, `read-tree HEAD`, `add -A`, `write-tree`, `commit-tree` and `update-ref` to save the handoff as `minilm-round3-snapshot`, commit `21df93472a4d31c3e10119796334f1743376fea0`. I compared a `checkout-index` export with the working tree, including the list of 91 tracked and nonignored untracked paths, every byte and all executable bits. The default `git archive` omitted 35 paths via export-ignore, so don't use it to recover the whole handoff. To recover all 91 files outside the working tree:

```bash
( d=$(mktemp -d); export GIT_INDEX_FILE="$d/index"
  git read-tree 21df93472a4d31c3e10119796334f1743376fea0
  git checkout-index --all --prefix="$d/r3/"; echo "$d/r3" )
```

As a portable alternative, [round3.patch](docs/benchmarks/round3.patch) covers the generator and tests on top of the two prior patches. I verified the source trees at all three steps, including regenerated kernels and the R3 operations test. The ignored weights and vendor files aren't in the snapshot. I ran the experiments in separate copies with independent autoloaders.

The thresholds set before edits were 4.00× vs each new original **and** at most 145.609 ms per steady workload on this M4. The 166.410 ms checkpoint doesn't pass. Same Apple M4, Darwin 24.6 arm64, Herd CLI PHP 8.4.23 NTS, Xdebug 3.5.3 with `XDEBUG_MODE=off`, 1G limit, 128M tracing buffer. `opcache_get_status(false)['jit']` reported enabled, on, kind 5, opt level 4, flags 6, buffer size 134217712. JIT debug 0 except separate trace runs. Waited at least three seconds after PHP writes. Serial timings. Model and seven-input script SHA256 matched R3:

```
2dede00453eceea79eada424e78bfb0781b6782325a848152ada78b1b3aa4aef  models/all-minilm-l6-v2/weights.bin
066bdd58df331b87d0dc94e2894651b10cb749a4019164d6bce67fbb18f02ed8  tools/benchmark-inference.php
```

Before edits `composer test` passed 92 tests with 5,353 assertions and two optional skips. `composer benchmark` measured 5.66 ms per layer, including .61 ms GELU. `composer accuracy` matched 25/25 published scores at four decimals. Each full comparison has ten complete steady workloads after one warmup and ten fresh-process cold runs. The batches contain 4 | 9,6 | 6,9,8,33 tokens. Cold includes load and all three calls, excluding interpreter/autoload startup. First means the median of **load + batch one per sample**, not the sum of two medians. Times are ms, midpoint median / nearest-rank p95, the maximum of ten. Throughput is 7000 / median ms. Peak is maximum PHP allocation in bytes, not RSS.

| Before edits | Steady | /s | Cold | Cold /s | Load cold | First | Peak steady | Steady batches 1/2/4 |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Original | 586.148/591.383 | 11.94 | 908.093/932.800 | 7.71 | 249.443 | 322.716 | 339424184 | 31.823/116.728/435.731 |
| R1 | 254.712/259.589 | 27.48 | 541.016/548.311 | 12.94 | 168.644 | 233.904 | 329642992 | 14.837/49.654/189.731 |
| R2 | 229.882/233.008 | 30.45 | 483.406/494.929 | 14.48 | 170.859 | 227.468 | 327599264 | 13.610/45.676/170.457 |
| R3 | 175.735/189.880 | 39.83 | 445.029/457.813 | 15.73 | 172.763 | 230.476 | 327599360 | 11.019/34.297/130.461 |

### Initial budget and trace evidence

The instrumented R3 workload took 176.399 ms, including 144.691 ms in products. The other 31.708 ms left **113.901 ms for products**, requiring 1.270×. The three projection directions totaled 138.310 ms. A 1.25× gain there would yield 148.737 ms overall, a 1.3× gain 144.481. The nine-row tiles alone took 81.655 ms. Even a 25% cut there would save only 20.414 ms. GELU's entire budget was 18.449 ms. Halving it would leave 167.175 ms. I used those ceilings for the scheduling, packing and table trials.

I captured register allocation and codegen IR separately. Debug flag 1 emitted zero bytes of disassembly. These are static counts, including cold paths, not executed instruction counts or hardware counters. I counted `double ... = ADD` lines with `:store` on the result, `MUL` lines with `:load` on an argument, `RULE(LOAD_INT)` and both `GUARD` and `GUARD_NOT` in the register-allocation loop body. This last convention includes six guards not in R3's count of 190. Codegen retained the scalar operations. The PHP [JIT array fetch implementation](https://github.com/php/php-src/blob/PHP-8.4/ext/opcache/jit/zend_jit_ir.c) distinguishes arrays that can hold references. R3 IR showed repeated base, length, packed-data and element-type reads, plus a reference branch. In a locally built panel the IR shared base and length reads and could guard the element directly, at the cost of extra index and overflow checks.

| Trace, height | Adds | Sum stores | Multiply reloads | Guards incl. negative | Integer loads |
|---|---:|---:|---:|---:|---:|
| R3 #74, 9 | 324 | 108 | 0 | 196 | 394 |
| Stagger #74, 9 | 324 | 108 | 0 | 196 | 394 |
| Early last use #74, 9 | 324 | 108 | 0 | 196 | 394 |
| Overlap edge columns #74, 9 | 324 | 108 | 17 | 199 | 409 |
| Two terms × 16 columns #74, 9 | 288 | 138 | 0 | 155 | 311 |
| R3 #90, 6 | 288 | 91 | 0 | 205 | 412 |
| Flat triples #98, 6 | 288 | 91 | 0 | 205 | 325 |
| Flat triples #77, 9 | 324 | 108 | 0 | 196 | 262 |
| Split panel #74, 9 | 324 | 108 | 0 | 194 | 268 |
| Object panel #77, 9 | 324 | 108 | 0 | 174 | 357 |
| Four-weight groups #74, 9 | 324 | 108 | 0 | 230 | 394 |
| Both panels #78, 9 | 324 | 108 | 0 | 229 | 262 |

R3 trace 74 reported eight exits at 151 to the single-step cleanup, then side trace 75 linked to 74. The first two schedule changes did the same. Flat triples reported eight exits at 134 to cleanup. No inner-loop blacklisting there. R3's two blacklisted exits were elsewhere. The improvements did not come from eliminating accumulator spills.

### Screens and decisions

Only full inference trials below can establish gains. The following small screens used real layer-0 FFN weights in both directions and heights 9, 8, 6, 4, 33. The screening index was three times the sum of the two directions weighted by 2,1,2,1,1 respectively. It is a comparative cost, not an end-to-end latency. Checked the same serialized result hash prefixes across variants. No screen contributes to the score.

* The R3 controls scored 43.68 and 43.91. Loading the first activation before the weights scored 43.40, alternating weight and activation loads 43.72, reversing only the last traversal 44.39, alternating traversal 44.21, resetting each activation on last use 43.22, combining reversal with those resets 43.02. Extra weight resets cost 45.91, distinct weight locals 47.92. Overlapping two edge columns to shorten the live interval cost 44.36. Half-height live groups reloaded weights, triggered 16 `trace too long` aborts and blacklisting at height nine, and scored 864.67. Streaming activations past persistent weight triples cost 59.60. In-expression assignments to weights, activations or both scored 45.29, 43.87 and 45.89. Swapping multiply operands scored 44.55. None survived a full control comparison.
* The new depth hypothesis was to spend spare FP registers **only on short tiles**, or trade a term for more reuse at the same trace budget. Four terms × four rows × 16 columns kept multiply reloads at zero with 60 sum stores per 256 adds vs 59/192. Layer-0 up/down took .431/.414 ms vs .452/.443 for three terms. Five terms cost .452/.427. Four terms at six rows and 16 columns failed to trace, and 12 columns cost .617/.595 vs .572/.555. The all-height four-term probe showed 48 `trace too long` aborts. At nine rows and 16 columns three terms also fell back. Two terms compiled but the screening index was 45.03 vs 43.50 and 44.67 controls, or 46.26 with R3 widths. Eleven and twelve rows at two terms scored 46.81 and 46.98. Eleven at three terms took 89 ms for 33 tokens vs 3.24. Only the short four-term hybrid warranted full timing.
* The GELU screen replayed all 691,200 pre-activation doubles from a separate instrumented workload. 536,710 were negative and 171 took the saturation branch. When the selected grid index is divisible by 32, PHP's division gives an integer rather than a double. R3 showed side traces just after that division and at the final sign choice. The first GELU trace had 18 static call sites and 46 positive guards vs 14 and 41 with a flat table, early sign and counted loop. With R3 controls 19.04/19.21 ms, exact multiplication by 1/32 took 17.83, object coefficients 17.32, both 16.62. With the reciprocal, sign via comparison took 16.49, sign multiplier 16.50, spaceship 18.65, boolean arithmetic 20.01. Copying a row then overwriting it cost 21.95 vs appending with a counted loop 16.50. Separate Horner assignments cost 16.19, a flat table 14.58, ten coefficient columns 15.66, separate positive and negative loops 16.47. With a flat table, counted loop and early sign, 12.44 to 12.58 vs 19.81/19.85 controls. A shared polynomial function later cost 20.49 vs 12.29 inline. Kept one flat table built on first use. No persisted coefficients or untimed setup in inference.
* Unlike Stage03's row grouping, R2's single-k panels and R3's activation transpose, these layouts grouped **three consecutive k terms together**. Flat activation triples scored 43.35 vs 44.48/44.72. Arrays of small panels scored 54.82, typed object panels 52.61 with foreach or 51.91 with indexing. Reindexing existing rows via `array_values` left IR unchanged, 44.99 vs 43.83/44.48. Array merge, spread and float mapping scored 44.80, 45.08 and 48.06. Copying rows via foreach with or without casts scored 43.53. Parallel row copies in a single PHP loop scored 42.98 without casts and 42.92 with. Later, sharing scaled indices across groups of two to four rows scored 43.49 to 43.68 vs 43.52 for one panel. No case for extra formats. All rearrangement is in the measured inference call.

### Complete trials

All of these runs used the unchanged inference script and matched the original hash in every sample. Ratios are `pre-base` / trial and `pre-r3` / trial. These denominators stayed fixed. Machine speed varied, so decisions use the adjacent controls as well. All `ctrl*` rows are unchanged R3 except `ctrlC`, which repeats `all_nest`. `near1` and `near2` also repeat R3.

| Trial | Steady median/p95 | vs original/R3 | Cold | First |
|---|---:|---:|---:|---:|
| ctrl1 | 174.998/181.862 | 3.349/1.004 | 442.595 | 228.181 |
| early_reverse | 176.083/185.595 | 3.329/0.998 | 443.595 | 231.430 |
| stagger | 175.772/179.679 | 3.335/1.000 | 443.911 | 229.710 |
| ctrl2 | 176.208/180.244 | 3.326/0.997 | 446.701 | 231.922 |
| ctrlG | 173.840/181.555 | 3.372/1.011 | 440.604 | 227.331 |
| g_mul | 174.711/180.998 | 3.355/1.006 | 439.945 | 226.879 |
| g_mul_flat | 171.398/177.595 | 3.420/1.025 | 438.614 | 228.905 |
| g_mul_flat_sgn_index | 168.989/175.811 | 3.469/1.040 | 436.314 | 228.806 |
| g_mul_flat_cond_index | 169.464/174.272 | 3.459/1.037 | 437.437 | 228.376 |
| g_mul_obj_seq_cond_index | 168.920/175.785 | 3.470/1.040 | 438.125 | 229.409 |
| ctrlG2 | 176.919/180.886 | 3.313/0.993 | 447.384 | 231.979 |
| ctrlA | 175.900/180.189 | 3.332/0.999 | 443.687 | 229.748 |
| act_flat | 171.583/176.703 | 3.416/1.024 | 453.622 | 232.222 |
| act_for | 203.480/206.578 | 2.881/0.864 | 486.268 | 234.926 |
| t_loop | 174.195/178.395 | 3.365/1.009 | 452.947 | 231.265 |
| t_loop_cast | 173.155/187.043 | 3.385/1.015 | 451.979 | 231.720 |
| quad | 173.862/177.867 | 3.371/1.011 | 398.238 | 205.468 |
| quad_both | 172.225/176.079 | 3.403/1.020 | 410.702 | 209.579 |
| ctrlQ | 175.960/180.822 | 3.331/0.999 | 447.556 | 232.263 |
| ctrlF | 177.859/182.709 | 3.296/0.988 | 450.418 | 233.246 |
| flatgel | 170.619/175.366 | 3.435/1.030 | 444.203 | 233.294 |
| plain_nest | 171.051/177.030 | 3.427/1.027 | 445.212 | 233.622 |
| tall_nest | 167.801/170.703 | 3.493/1.047 | 448.001 | 234.111 |
| six_nest | 166.154/168.940 | 3.528/1.058 | 450.843 | 233.258 |
| all_nest | 165.737/169.046 | 3.537/1.060 | 454.900 | 237.334 |
| all_third | 165.777/169.281 | 3.536/1.060 | 453.800 | 236.378 |
| all_counter | 165.409/171.403 | 3.544/1.062 | 456.184 | 239.219 |
| tall_short | 166.783/172.504 | 3.514/1.054 | 448.488 | 234.490 |
| att_4 | 164.082/169.844 | 3.572/1.071 | 450.588 | 236.955 |
| att_8 | 164.197/169.588 | 3.570/1.070 | 450.049 | 236.704 |
| att_4_keep | 165.493/168.961 | 3.542/1.062 | 457.074 | 239.434 |
| ctrlF2 | 178.516/183.917 | 3.283/0.984 | 455.034 | 235.317 |
| cold_list | 166.611/169.638 | 3.518/1.055 | 452.825 | 235.386 |
| cold_fc | 167.645/175.693 | 3.496/1.048 | 459.032 | 238.600 |
| cold_reset | 165.764/169.346 | 3.536/1.060 | 450.933 | 233.941 |
| cold_reverse | 166.019/169.339 | 3.531/1.059 | 456.146 | 237.615 |
| cold_bias | 166.205/170.102 | 3.527/1.057 | 452.545 | 235.146 |
| ctrlC | 166.019/169.375 | 3.531/1.059 | 453.561 | 236.434 |
| pages | 4316.147/4535.087 | 0.136/0.041 | 4722.544 | 498.903 |
| pages_all | 4431.866/4447.715 | 0.132/0.040 | 4871.646 | 501.840 |
| near1 | 178.793/182.978 | 3.278/0.983 | 458.098 | 238.886 |
| unfused | 165.918/168.702 | 3.533/1.059 | 456.397 | 237.050 |
| proposal | 163.873/168.939 | 3.577/1.072 | 453.116 | 237.230 |
| nopanel | 168.991/172.964 | 3.469/1.040 | 446.685 | 237.553 |
| repeat | 164.591/167.160 | 3.561/1.068 | 454.501 | 239.662 |
| near2 | 180.025/203.200 | 3.256/0.976 | 458.226 | 238.830 |

* `early_reverse` freed each activation just after its last use in reverse row order. `stagger` interleaved the first six operand reads. Both were within the R3 controls. Rejected.
* `g_mul` replaced the division by 32. Alone it did not help consistently. `g_mul_flat` also flattened the table. The `sgn_index` and `cond_index` versions used counted input loops and a sign multiplier or early conditional negation. The alternative `obj_seq_cond_index` held ten typed properties per grid point with explicit Horner assignments. This eliminated fewer calls and added a class without a clear win. `profile-g_mul_flat_sgn_index` took 169.518 ms including 10.184 ms GELU, down 8.265 ms. `flatgel` and `plain_nest` replaced the second table with one shared by both APIs, explicit Horner assignments vs a nested expression. Kept the former, including the simpler conditional negation. Both evaluate Horner from coefficient 9 down to 0. No change to the grid, coefficients or saturation.
* `act_flat` and `act_for` used flat or object triple panels with R3 GELU. Only flat won, at the expense of cold compilation. `t_loop` and `t_loop_cast` copied the rows in one loop without interleaving, first without and then with explicit float conversions. Less gain and slower cold. `tall_nest`, `six_nest`, `all_nest` added flat triple panels to nested flat GELU for heights ≥8, ≥6 or all. Kept ≥6: the extra .417 ms with all heights cost 4.057 ms cold, mostly on the first call. Reject `all_third` and `all_counter`, which split the panel to share indices or carried a second induction variable. The gain didn't justify the complexity or cold cost. `tall_short` used four terms only up to height four with panels starting at eight. It helped the short call but not the whole workload enough to justify a second depth.
* `quad` repacked the 36 projection tensors in a scratch copy, grouping four output rows per array, then three consecutive k terms per row at each step. This differs from R2's sixteen outputs per single k. No recomputation or precision change: copied twelve-byte slices of the original F32 stream, then reversed the permutation and checked the entire binary against the source SHA256. Extra conversion, median of ten read/reorder/write passes excluding verification, took 240.147 ms. Both files were 90,261,504 bytes each. The packed copy's checksum was `05e428942a1dfa692aa6583cc3555ccc14291513f65352519a3952e3a77f7679`. Cold load 176.636 ms and peak 262,588,176 bytes, or 178.504 ms and 262,588,296 bytes with `quad_both` adding activation panels. The scratch decoder was for projections only. `pages` and `pages_all` tried to avoid that conversion by unpacking four contiguous source rows at a time and carrying dynamic offsets for the three steps, without or with panels and flat GELU. Load 185.503/185.250 ms, peak 262,588,240/262,544,432 bytes. The combined version logged 64 JIT compilation errors and blacklisting. Reject all weight changes. Even the repacked file failed to beat just packing activations. The retained version needs no conversion, zero extra model bytes and no loader changes.
* A `gc_status()` diagnostic showed that fewer weight arrays helped cold time: R3 spent 32.58 ms in one collection by the first call and 53.52 ms in two by the second, vs zero collections for `quad`. Loading the two generated classes alone took 2.824/2.393 ms vs 2.712/2.295. I left the process's GC settings alone. The cold motivation for `cold_*` was to recover some of those 53 ms without changing storage. Destructuring slices (`list`), iterating chunks (`fc`), clearing weight locals (`reset`), moving row loads before biases (`reverse`) and introducing a bias local (`bias`) were all close to or worse than `ctrlC`. Reject. There was no reason to expect these changes alone to close the steady gap.
* `profile-all_nest` took 166.284 ms, with 143.028 in products and 9.575 in GELU. The 61.745 ms in attention included 47.401 ms in projections. Even deleting all 14.344 ms of the remainder couldn't meet the goal. Unlike R2's scale/softmax fusion, `att_4` and `att_8` read each 32-wide Q and K head directly, accumulated four or eight keys per pass, applied scale only after the last ordered addition and read V columns without a slice. Still used the original masked softmax and P·V. `att_4_keep` only changed the V path, not worth it alone. The combined four-key version improved 64/128/256-token medians from 154.022/327.751/778.556 to 151.784/320.319/750.309, the eight-key one to 151.457/318.608/743.377. Kept four for smaller code, token tails and equivalent primary latency. The final version doesn't hold an extra scores matrix across heads.
* `proposal` and `repeat` are the integrated source in scratch copies. Against `unfused`, direct attention saved 2.045/1.327 ms. Against `nopanel`, packing saved 5.118/4.400 ms. These are separate ablations, not additive estimates. Even without panels, GELU plus attention saved about 10 ms vs `near1/2`. The final code kept the single-step fallback, end-of-loop resets and lazy tall class. No changes to tokenization, positions, sentence handling, pooling, model format, public signatures or inference benchmark.

### Reprofile and verification

Separate instrumented copies measured `hrtime(true)` on entry and in `finally`. Reset counters before each workload, sum by method and projection shape, time each tile dispatch, then take medians across the ten complete workloads. Rows overlap. The last product figure includes the new `scores32` timer **before** taking the median, because those dot products no longer call `matmulTransposed`. On its own `scores32` measured 2.734 ms, including scaling. The V column reads are in `Attention`, not `transpose`.

| Stage, ms | Original | R1 | R2 | R3 | Final |
|---|---:|---:|---:|---:|---:|
| Instrumented total | 601.767 | 258.581 | 233.508 | 176.399 | 164.024 |
| Tokenizer encode | .097 | .100 | .095 | .085 | .091 |
| Embedding | 1.109 | 1.094 | 1.196 | 1.096 | 1.125 |
| All products | 565.177 | 219.878 | 201.043 | 144.691 | 143.299 |
| 384 to 384 | 187.312 | 73.178 | 66.526 | 47.553 | 47.511 |
| 384 to 1536 | 187.050 | 72.401 | 65.643 | 46.819 | 45.769 |
| 1536 to 384 | 185.082 | 67.997 | 62.795 | 43.938 | 44.031 |
| Attention | 201.064 | 87.313 | 80.454 | 61.382 | 59.124 |
| Softmax | 1.707 | 1.737 | 1.702 | 1.676 | 1.714 |
| Feed-forward | 398.121 | 167.960 | 150.095 | 112.088 | 101.971 |
| GELU | 23.453 | 24.662 | 18.787 | 18.449 | 9.324 |
| Add | 1.738 | 1.794 | 1.828 | 1.811 | 1.853 |
| LayerNorm | 2.767 | 2.787 | 2.951 | 2.740 | 2.888 |
| Mean pooling | .082 | .081 | .079 | .076 | .079 |
| Normalize | .018 | .019 | .017 | .017 | .018 |

| Height | R3 square/up/down ms | Final square/up/down ms |
|---:|---:|---:|
| 9 | 27.950/27.540/26.165 | 27.852/26.823/26.156 |
| 8 | 5.087/4.970/4.674 | 5.007/4.816/4.622 |
| 6 | 11.204/11.043/10.304 | 11.175/10.781/10.309 |
| 4 | 3.163/3.106/2.777 | 3.267/3.168/2.895 |

The original and final profiles differ by −74.6% in products, −70.6% in attention, −74.4% in feed-forward, −60.2% in GELU, −6.2% in tokenization and +4.4% in LayerNorm. No isolated tokenizer or normalization change. The intervening controls shifted by several ms. The adjacent panel ablation is a better estimate of its effect than subtracting profiles taken much farther apart. The final candidate's nine-row trace 63 still had 108 sum stores, 324 adds, no multiply reloads and 262 integer loads. Its eight reported exits at 134 led to the tail and side trace 64. The six-row trace 82 had 91 stores, 288 adds and 325 integer loads. No dense inner-loop blacklist.

* `composer test`: 95 passed, 0 failed, 2 skipped, 7,719 assertions. Neither `tests/fixtures/reference-embeddings.json` nor `tests/fixtures/tokenizer-reference.json` exists. No Python parity claim. `composer accuracy`: 25/25 identical to four decimals, max absolute error 4.9e-5 and mean 2.0e-5, unchanged.
* `composer benchmark`: 5.75 ms per synthetic 16-token layer vs 5.66 before. GELU .41 vs .61 ms, heads .40 vs .32. This best-of-three tool calls the old sliced head operations itself, not the new attention method. No win claimed on this diagnostic.
* Dense tests passed with CLI OPcache disabled, JIT off, restricted status and unavailable status, 129 assertions per run. The GELU and 32-feature attention filters passed with the latter three settings, 3,134 and 16 assertions. With JIT, the tall class was unloaded for 4×48 and 9×32 and loaded for 9×48, all at k=128. With JIT off it stayed unloaded. Tested PHP 8.4.23 only, not older engines.
* `tests/Tensor/OperationsTest.php` checks mixed panels, both projection depths, inner remainders and cancellation at the last triple before a two-term tail. `tests/Tensor/ActivationTest.php` compares encoded doubles at both sides of the grid ties, signed zeros, subnormals, extremes, saturation and NaN behavior. `tests/Layers/LayersUnitTest.php` checks masked and unmasked 32-feature heads against the original sliced calculation, including every key remainder and a nonzero head offset. Existing exact 32-output P·V tests still pass.
* A separate R3 vs final check matched SHA256 `6503dd23bd9c2dfef83bdac7b657e91d4a20cb36d4a8c2aab9cbdea61ba444ca` for the serialized GELU replay and `012872ba0c9583c9b4d3bde2fe442bd9d2101f797c398efce9cb102230c2b79d` for the little-endian double bytes of 52,333 edge/random outputs including NaNs, with and without JIT. Interpreter GELU alone got slower in that screen, 109.40 to 122.03 ms. The whole interpreter workload is reported separately.
* Changes: `src/Tensor/Activation.php`, `src/Layers/Attention.php`, `tools/generate-dense.php`, its two generated files, the three tests above, this log, the R3 patch and [R4 samples](docs/benchmarks/round4.jsonl). Two regenerations matched each other and the measured candidate byte for byte. SHA256 `b2e24ee443e8a8e426c6f5236cdee55cb0faa8ae5d4a55b795f412027d6e8c2f` for `src/Tensor/DenseKernel.php` and `b8700394ef6cb533082fed4983968da56f77c2f0fc1c4ac6abfd3c03cf6b8a22` for `src/Tensor/DenseTallKernel.php`.

### Final paired comparisons

Each letter was a fresh serial series, original → R1 → R2 → R3 → final. These steady medians alone determine the score. No debugging or profiling during timed comparisons. Activation packing is inside inference. The model files and the seven inputs are unchanged.

| Steady | Median/p95 | Sentences/s | Load once | Peak bytes | Batches 1/2/4 |
|---|---:|---:|---:|---:|---:|
| baseA | 611.041/612.470 | 11.46 | 274.718 | 339424184 | 33.266/122.086/455.316 |
| r1A | 261.381/263.881 | 26.78 | 180.168 | 329642992 | 15.060/50.865/195.062 |
| r2A | 236.547/240.633 | 29.59 | 181.656 | 327599264 | 14.033/46.741/175.636 |
| r3A | 179.034/185.061 | 39.10 | 184.237 | 327599360 | 11.184/34.988/132.707 |
| finalA | 164.197/168.029 | 42.63 | 177.020 | 327526528 | 10.768/32.215/121.064 |
| baseB | 611.276/627.527 | 11.45 | 271.486 | 339424184 | 33.272/122.374/455.589 |
| r1B | 261.711/264.852 | 26.75 | 178.950 | 329642992 | 15.120/50.832/195.160 |
| r2B | 236.157/240.175 | 29.64 | 184.196 | 327599264 | 13.900/46.820/175.662 |
| r3B | 178.513/183.882 | 39.21 | 179.352 | 327599360 | 11.076/34.866/132.446 |
| finalB | 164.947/169.833 | 42.44 | 184.682 | 327526528 | 10.784/32.332/121.132 |

| Cold | Median/p95 | Sentences/s | Median load | Peak bytes | Batches 1/2/4 | First |
|---|---:|---:|---:|---:|---:|---:|
| baseA-cold | 942.138/960.081 | 7.43 | 260.544 | 339424216 | 76.161/148.522/458.484 | 336.454 |
| r1A-cold | 563.557/572.018 | 12.42 | 177.024 | 329642992 | 68.488/101.888/216.021 | 245.591 |
| r2A-cold | 496.225/498.890 | 14.11 | 176.322 | 327599264 | 58.817/76.917/183.577 | 235.082 |
| r3A-cold | 455.980/463.432 | 15.35 | 177.480 | 327599360 | 59.378/76.305/142.743 | 237.257 |
| finalA-cold | 448.950/491.426 | 15.59 | 178.225 | 327526528 | 58.197/79.439/134.704 | 235.829 |
| baseB-cold | 945.950/960.424 | 7.40 | 263.519 | 339424216 | 76.369/148.611/457.850 | 339.453 |
| r1B-cold | 566.202/573.524 | 12.36 | 178.716 | 329642992 | 68.516/102.616/216.247 | 247.715 |
| r2B-cold | 502.293/510.680 | 13.94 | 179.471 | 327599264 | 59.533/78.032/185.296 | 239.806 |
| r3B-cold | 458.585/473.526 | 15.26 | 177.482 | 327599360 | 59.673/76.661/143.129 | 237.794 |
| finalB-cold | 453.726/467.672 | 15.43 | 178.042 | 327526528 | 58.051/80.979/135.661 | 235.892 |

Speedup = reference / final. Time reduction = 100 × (1 − final / reference). Historical rows use the R1, R2 and R3 log medians, not new measurements.

| Reference | Steady A | Steady B | Cold A | Cold B |
|---|---:|---:|---:|---:|
| Fresh original | 3.721×, 73.13% | 3.706×, 73.02% | 2.099×, 52.35% | 2.085×, 52.03% |
| Historical original | 3.547×, 71.81% | 3.621×, 72.38% | 2.012×, 50.29% | 2.027×, 50.67% |
| Fresh R1 | 1.592×, 37.18% | 1.587×, 36.97% | 1.255×, 20.34% | 1.248×, 19.87% |
| Historical R1 | 1.546×, 35.31% | 1.555×, 35.70% | 1.211×, 17.42% | 1.208×, 17.24% |
| Fresh R2 | 1.441×, 30.59% | 1.432×, 30.15% | 1.105×, 9.53% | 1.107×, 9.67% |
| Historical R2 | 1.438×, 30.47% | 1.438×, 30.48% | 1.100×, 9.08% | 1.092×, 8.40% |
| Fresh R3 | 1.090×, 8.29% | 1.082×, 7.60% | 1.016×, 1.54% | 1.011×, 1.06% |
| Historical R3 | 1.087×, 7.98% | 1.091×, 8.37% | 1.003×, 0.31% | 0.991×, -0.92% |

Steady p95 fell 72.57%/72.94% vs fresh original. Throughput rose 272.14%/270.59% and peak PHP bytes fell 3.51%. Cold p95 fell 48.81%/51.31% and median load fell 31.60%/32.44%. These loader improvements came from earlier rounds. Vs R3, all steady batches improved, peak fell 72,832 bytes, and load through the first call fell 1.428/1.902 ms. Cold batch two took 3.134/4.318 ms longer, including compilation of the packed loops. Cold p95 **rose 6.04%** in A, where the slowest run spent 211.979 ms in load. It fell 1.24% in B. I kept the slow sample. No repeatable load or tail-latency win over R3 claimed.

### Separate diagnostics

One model per version with one warmup and ten full `embed()` calls per length in ascending order. Each string repeats `word ` N−2 times with two special tokens. Verified token counts. PHP peaks are cumulative. Each cell lists 64/128/256 in that order unless already labeled.

| Version | Load once | 64 median/p95 | 128 median/p95 | 256 median/p95 | Sentences/s | Peak bytes |
|---|---:|---:|---:|---:|---:|---:|
| base | 245.981 | 518.645/538.270 | 1075.376/1077.258 | 2320.848/2330.032 | 1.93/0.93/0.43 | 339223976/344817448/367148584 |
| r1 | 176.790 | 230.127/254.969 | 485.833/490.315 | 1096.987/1102.735 | 4.35/2.06/0.91 | 334334936/344751960/367017560 |
| r2 | 178.854 | 211.458/236.249 | 439.432/441.301 | 1009.694/1015.656 | 4.73/2.28/0.99 | 330481720/336838432/351175712 |
| r3 | 179.192 | 164.825/191.736 | 345.222/354.627 | 810.373/824.012 | 6.07/2.90/1.23 | 330578600/336838528/351175808 |
| final | 184.507 | 151.733/176.403 | 320.367/323.780 | 748.960/762.681 | 6.59/3.12/1.34 | 330420136/336622888/350836952 |

| Interpreter, CLI OPcache off | Median/p95 | Sentences/s | Load once | Peak bytes | Batches 1/2/4 |
|---|---:|---:|---:|---:|---:|
| base-off | 6078.831/6098.509 | 1.15 | 267.000 | 339878784 | 321.743/1210.226/4546.660 |
| r1-off | 4231.869/4245.893 | 1.65 | 178.885 | 330245256 | 230.524/831.869/3170.408 |
| r2-off | 4153.081/4163.013 | 1.69 | 171.721 | 328244536 | 227.328/823.764/3101.534 |
| r3-off | 4144.894/4154.994 | 1.69 | 189.694 | 328268488 | 226.524/820.656/3096.496 |
| final-off | 4249.828/4289.152 | 1.65 | 180.318 | 328213464 | 232.880/848.450/3173.107 |

Interpreter speedup was 1.430× vs original. Elapsed time rose 2.53% vs R3, so I repeated both versions in succession. R3 `near-interp-off` took 4408.500/4421.485 ms and final `repeat-interp-off` took 4189.296/4206.337 ms, a 4.97% reduction in the repeat. The R3 controls differ by more than either change. No repeatable interpreter improvement claimed. These results and the long inputs are outside the primary score.

`docs/benchmarks/round4.jsonl` follows R3's `[label,total_ms,load_ms,peak_bytes,batch1_ms,batch2_ms,batch4_ms,sha256]`. Profiles append a stage map. Length runs substitute `[tokens,0,0]`. All 158 labels have ten samples. Verified every serialized output SHA256 against the R3 log, including all trials and profiles:

```
1340 samples  7 sentences  3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57
  80 samples   64 tokens   aa629d564932ba6246c0e6841e1fe85630b942220c16a82a24e4a1ee981c48ed
  80 samples  128 tokens   3a60b88f8502fc67873896b47a7dcdfb4dba5f58ee2446fe931627179c2374b6
  80 samples  256 tokens   56edea9d4dff200d2c3e94237640fe7bb3929b3c3c8d147305de4dd536146493
```

### Remaining gap

**4× is INCOMPLETE.** The two fresh original/4 limits were 152.760 and 152.819 ms. The final medians missed even these by 11.437 and 12.128 ms. They exceeded the stricter 145.609 ms M4 limit by **18.588 and 19.338 ms**, requiring another 11.32% and 11.72% reduction. The fresh originals were slower than the historical originals. No comparison reached 4×.

Products still take 143.299 of 164.024 ms, 87.4%. At fixed other costs they must fall to 124.884 ms, another 1.147×. Even free GELU would leave 154.700 ms. Most of the panel benefit came without reducing the 108 sum stores. More terms hit trace limits, and smaller live groups lost operand reuse. Another attempt should first demonstrate fewer loads and guards per ordered addition on the 9- and 6-row loops **with compiled traces**. A PHP JIT that vectorizes across independent outputs without contracting multiply and add or reordering sums would be worth testing. A native implementation would need explicit approval to change the pure-PHP constraint. No such change was made.

### Reproduce round 4

Bash, from this working tree with the model setup at the start of this log. The first three patches and regeneration avoid needing local snapshot branches. The commands leave the existing samples alone. The full pairs and separate interpreter and length checks may take several minutes. The files in `$d` below are the script's original unlabeled lines. To make R4 rows, prepend the file stem as a JSON string to each array, using `version-64`, `version-128` or `version-256` for the length samples.

```bash
set -eu
export XDEBUG_MODE=off
root=$PWD
rev=95b7c08eb8c676bae7af9dc18de61f9115ab0d91
d=$(mktemp -d)
for v in base r1 r2 r3; do
    mkdir "$d/$v"
    git archive "$rev" src composer.json | tar -xf - -C "$d/$v"
    ln -s "$root/models" "$d/$v/models"
    if [ "$v" = base ]; then
        mkdir "$d/$v/tools"
        cp tools/benchmark-inference.php "$d/$v/tools/"
    else
        mkdir -p "$d/$v/tests/Tensor"
        for f in ActivationTest OperationsTest; do
            git show "$rev:tests/Tensor/$f.php" > "$d/$v/tests/Tensor/$f.php"
        done
        (cd "$d/$v"
         for i in $(seq 1 "${v#r}"); do
             git apply "$root/docs/benchmarks/round$i.patch"
             php tools/generate-dense.php
         done)
    fi
    cmp tools/benchmark-inference.php "$d/$v/tools/benchmark-inference.php"
    (cd "$d/$v" && composer dump-autoload)
done
composer dump-autoload
for i in 1 2; do
    php tools/generate-dense.php
    shasum -a 256 src/Tensor/Dense*Kernel.php > "$d/kernels$i"
done
cmp "$d/kernels1" "$d/kernels2"
shasum -a 256 models/all-minilm-l6-v2/weights.bin tools/benchmark-inference.php \
    "$d"/r{1,2,3}/src/Tensor/Dense*Kernel.php src/Tensor/Dense*Kernel.php
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
sleep 3
p -r 'var_dump(PHP_VERSION,getenv("XDEBUG_MODE"),ini_get("opcache.jit_debug"),opcache_get_status(false)["jit"]);'
composer test
composer benchmark
composer accuracy
php -d memory_limit=1G -d opcache.enable_cli=0 tests/run.php Dense
for opt in opcache.jit=off opcache.restrict_api=/nonexistent disable_functions=opcache_get_status; do
    for f in Dense Gelu Attention32; do p -d "$opt" tests/run.php "$f"; done
done
suite(){
    p tools/benchmark-inference.php > "$d/$1.jsonl"
    for i in {1..10}; do p tools/benchmark-inference.php --cold; done > "$d/$1-cold.jsonl"
}
for pair in A B; do
    for v in base r1 r2 r3; do (cd "$d/$v" && suite "$v$pair"); done
    suite "final$pair"
done
for v in base r1 r2 r3 final; do
    dir="$d/$v"; if [ "$v" = final ]; then dir=$root; fi
    (cd "$dir"
     p -r '
        require "vendor/autoload.php";
        $t=hrtime(true); $m=MinilmPhp\Model\MiniLM::load(getcwd()."/models/all-minilm-l6-v2");
        $load=(hrtime(true)-$t)/1e6;
        foreach ([64,128,256] as $n) {
            $s=str_repeat("word ",$n-2);
            if ($m->tokenizer()->encode($s)->length()!==$n) throw new Exception("length");
            for ($i=0;$i<=10;++$i) {
                $t=hrtime(true); $r=$m->embed($s); $ms=(hrtime(true)-$t)/1e6;
                if ($i) echo json_encode([$ms,$load,memory_get_peak_usage(),$n,0,0,hash("sha256",serialize($r))]),PHP_EOL;
            }
        }' > "$d/$v-long.jsonl"
     php -d memory_limit=1G -d opcache.enable_cli=0 -d opcache.jit=disable \
        tools/benchmark-inference.php > "$d/$v-off.jsonl")
done
for flag in 0x4003f001 0x8003f001; do
    (cd "$d/r3" && p -d opcache.jit_debug=$flag tools/benchmark-inference.php --cold > /dev/null 2> "$d/r3-$flag.ir")
    p -d opcache.jit_debug=$flag tools/benchmark-inference.php --cold > /dev/null 2> "$d/final-$flag.ir"
done
echo "$d"
```

For a bitwise check independent of the new scalar implementation, use `p` and `$d` from above. This compares the encoded doubles, including NaNs, against the restored R3. It also checks every stored hash, including the profiles and the repeated interpreter controls.

```bash
for dir in "$d/r3" "$root"; do
    (cd "$dir" && p -r '
        require "vendor/autoload.php";
        use MinilmPhp\Tensor\{Matrix,Activation};
        $v=[-0.0,0.0,NAN,INF,-INF,PHP_FLOAT_MAX,-PHP_FLOAT_MAX,PHP_FLOAT_MIN,-PHP_FLOAT_MIN,5.0e-324,-5.0e-324];
        for ($i=0;$i<387;$i++) foreach ([1.0,1.0+PHP_FLOAT_EPSILON,1.0-PHP_FLOAT_EPSILON] as $f) {
            $x=$i/64.0/0.70710678118654752440*$f; $v[]=$x; $v[]=-$x;
        }
        mt_srand(42);
        for ($i=0;$i<50000;$i++) $v[]=mt_rand()/mt_getrandmax()*18-9;
        $r=Activation::gelu(Matrix::fromRows([$v]))->row(0);
        echo hash("sha256",pack("e*",...$r)),PHP_EOL;')
done
php -r '
    $expected=[
        0=>"3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57",
        64=>"aa629d564932ba6246c0e6841e1fe85630b942220c16a82a24e4a1ee981c48ed",
        128=>"3a60b88f8502fc67873896b47a7dcdfb4dba5f58ee2446fe931627179c2374b6",
        256=>"56edea9d4dff200d2c3e94237640fe7bb3929b3c3c8d147305de4dd536146493",
    ];
    $count=[];
    foreach (file("docs/benchmarks/round4.jsonl") as $line) {
        $r=json_decode($line,true,512,JSON_THROW_ON_ERROR);
        $n=preg_match("/-(64|128|256)$/",$r[0],$m) ? (int)$m[1] : 0;
        if ($r[7]!==$expected[$n] || ($n && $n!==$r[4])) throw new Exception($line);
        $count[$r[0]]=($count[$r[0]]??0)+1;
    }
    if (count($count)!==158 || min($count)!==10 || max($count)!==10) throw new Exception("sample counts");
    echo array_sum($count)," samples verified",PHP_EOL;'
```

## Round 5: 4× INCOMPLETE

The retained change speeds up long sentences. It does not improve the seven-input score beyond noise. None of the new execution models for the three large projections justified replacing R4. I kept the original ordered reductions and model format.

### Recovery and controls

`main` and HEAD stayed at `95b7c08eb8c676bae7af9dc18de61f9115ab0d91`. Before editing or generating PHP I exported `git ls-files --cached --others --exclude-standard -z` with `COPYFILE_DISABLE=1 tar -cf ... --null -T ...`. A separate extraction matched all 94 paths, bytes and executable bits, including the benchmark data, prompts, tests and both kernels. To restore the local archive outside the checkout:

```bash
a=/tmp/minilm-r5.wD5b8m/r4.tar
shasum -a 256 "$a"  # 746cd8d86465d36420f02eb9d323925365bc842c3578c375142de704a41119d9
r=$(mktemp -d); tar -xf "$a" -C "$r"; echo "$r"
```

The archive is temporary. [round4.patch](docs/benchmarks/round4.patch) plus regeneration recovers the R4 code and tests on top of R3 without `/tmp` or local branches. I made the diff with a separate index based on `21df93472a4d31c3e10119796334f1743376fea0`. Ignored weights and autoloaders aren't in the archive. For a full extraction, link `weights.bin` inside the **existing** model directory. An initial nested symlink failed before inference. A first profiling wrapper also collided with the top-level `$batch` variable and stopped before inference. Both were fixed in scratch copies.

Apple M4, Darwin 24.6 arm64, Herd PHP 8.4.23 NTS, `XDEBUG_MODE=off`, 1G, 128M tracing JIT. `opcache_get_status(false)['jit']` reported enabled and on, kind 5, opt level 4, flags 6, buffer 134217712. Debug 0 for serial timings, at least three seconds after PHP writes. Same R4 hashes before and after:

```
2dede00453eceea79eada424e78bfb0781b6782325a848152ada78b1b3aa4aef  models/all-minilm-l6-v2/weights.bin
066bdd58df331b87d0dc94e2894651b10cb749a4019164d6bce67fbb18f02ed8  tools/benchmark-inference.php
```

Before optimization, `pre-base` steady median/p95 594.142/598.446 ms, cold 922.717/940.448. `pre-r4` steady 160.112/165.309, cold 435.718/461.984. Composer tests passed 95 with 7,719 assertions and two skips. Layer diagnostic 5.31 ms, 25/25 published similarities matched to four places.

### Projection budget and compiler evidence

Separate copies timed stage entry and exit in `finally`, grouping by batch and linear direction. The generator timed tile calls and panel construction separately. The initial median was 161.146 ms. Adding `matmulTransposed` and `scores32` **within each sample** gave 140.138 ms, including 2.658 ms for `scores32`. At unchanged other cost, 124.601 ms remained for products. The three linear directions took 134.516 ms. A 15% cut across them would save 20.177 ms, enough even for the historical R4 gap. A 15% cut confined to nine-row calls would save only 11.864 ms. All panel copies together took 3.583 ms. Emitting panels directly without also cutting fetches could not suffice.

I inspected PHP-8.4 [trace compilation](https://github.com/php/php-src/blob/PHP-8.4/ext/opcache/jit/zend_jit_trace.c), [IR generation](https://github.com/php/php-src/blob/PHP-8.4/ext/opcache/jit/zend_jit_ir.c) and [builtin return metadata](https://github.com/php/php-src/blob/PHP-8.4/Zend/Optimizer/zend_func_infos.h). `ZEND_FETCH_DIM_R` can guard packedness once but still checks the index against `nNumUsed`. `zend_jit_guard_fetch_result_type` emits an extra reference path for `MAY_BE_ARRAY_OF_REF`. The property path passes true for dereferencing even for the guarded reads in the record trial. The signature table allows references for `array_values` but not `unpack`. The distinction mattered only where the trace retained the construction information.

Separate 0x4003f001 and 0x8003f001 runs showed 648 scalar FP binary operations for R4 trace 63. The first add loaded a sum and the third stored it. Its eight reported exits at 134 went to cleanup, then trace 64 linked back. Trace 82 had 576 FP operations and eight cleanup exits at 130. The blacklisted exit 14/6 was in attention, not a dense inner loop. Debug 1 alone emitted zero bytes of assembly. These are **static loop IR counts**, not hardware counters. Stores and reloads count `:store` on double ADD and `:load` on MUL. Guards include `GUARD_NOT` and cold paths. Fetches count scalar operand values, not addresses, bias or partial outputs.

| Execution, rows | Ordered adds | Operand values fetched | Sum stores | MUL reloads | Integer loads | Guards |
|---|---:|---:|---:|---:|---:|---:|
| R4, 9 | 324 | 63 | 108 | 0 | 262 | 196 |
| R4, 6 | 288 | 66 | 91 | 0 | 325 | 205 |
| Record, 9 | 324 | 63 | 108 | 0 | 209 | 165 |
| List record, 9 | 324 | 63 | 108 | 0 | 281 | 201 |
| Generator, 9 | 324 | 63 | 103 | 55 | 379 | 255 |
| Fiber with resolved unpack, 9 | 324 | 63 | 108 | 0 | 98 | 195 |
| Same, bounded addresses, 9 | 324 | 63 | 108 | 0 | 98 | 134 |
| Same, bounded addresses, 6 | 288 | 66 | 91 | 0 | 101 | 140 |
| Locally rebuilt Fiber weights, 9 | 324 | 63 | 103 | 55 | 74 | 192 |
| Independent resident streams, 9 | 324 | 63 | 108 | 0 | 143 | 165 |
| R4 with panel address proof only, 9 | 324 | 63 | 108 | 0 | 262 | 170 |
| Fiber column fold, 9 | 216 | 24 weights + 216 local reads | 2 | 216 | 261 | 131 |
| Object column fold, 9 | 216 | 24 weights + 216 local reads | 2 | 216 | 301 | 101 |

R4 used .194 scalar fetches, .605 guards and .333 annotated sum stores per nine-row add. The bounded Fiber kept the fetch and store rates but cut guards to .414 and integer loads from .809 to .302. The fold cut annotated sum stores to .009 per add but needed one activation reload per add, plus nine partial output reads and writes per 216 adds. Fewer guards or fewer annotated spills alone didn't predict throughput.

### Designs and falsification

* `record` changed the unit of ownership from a general array per output to one readonly object per 36 weights. A generated class held three consecutive coefficients for each of twelve outputs. One record lookup should make class checks and fixed field offsets replace 36 independent bounds checks. A 15% projection win would save 20.2 ms. I compared against `listrec` with identical record boundaries and a same-width row control. The trace still tested for references. Steady latency improved by about 5 ms at a cost of over 200 ms in load and a 327.563 ms worst steady sample. `listrec` was slower and used 421.5 MB. Reject both.
* `gen` kept the decoder's output and projection in the same suspended generator. Each invocation sent fresh inputs and bias into the frame. No weight layout conversion, results memoization or parallelism. The goal was to keep a reference-free local array live for the model lifetime and remove most of the 262 integer loads without copying weights per inference. The disproof was loss of type information at the boundary: even a one-height diagnostic produced 379 integer loads and 55 multiply reloads. Chunked rows (`gen_chunk`), rebuilding a typed local (`gen_loc`) and grouping triples inside the same frame (`gen_inter`) did not restore throughput.
* A synchronous `Fiber::suspend` in an ordinary function isolated the effect of the generator boundary. With an unqualified `unpack` the nine-row loop still had 262 integer loads. With a statically resolved `\unpack` (`fiber_global`) this fell to 98. `fiber_loc` instead built a float-only local. `bounded` used the resolved builtin, released the input bytes and exposed 31-bit offsets to SSA so literal displacements no longer needed individual overflow checks. Even an optimistic 15% saving failed in complete workloads. The first several samples stayed slow, as did cold compilation. No Fiber or generator ships.
* `stripe` gave the same live frame twelve independent, reference-free decoder results indexed in lockstep. It removed most offset checks but made FFN reads slower. A locality control (`skew`) separated allocations with 8 KiB spacers and did not recover the loss. On synthetic equal-valued 9-row FFN expansion, keeping distinct physical rows, cycling twelve physical rows or aliasing a single row under unchanged R4 took .827/.838/.831 ms and .864/.852/.839 on repeat. The smaller working set didn't explain a 15% opportunity. Explicitly tying the operand names was **not** a valid memory-only control: common subexpression elimination reduced 324 multiplications to 27 with tied weights, 36 with tied activations and 3 with both. No tied-data result entered inference or the score.
* `fold` changed which loop carries the state. A generated program decoded a 24-feature window for all queries into scalar locals **once for all output columns**. Its hot loop walked columns, loaded one partial per query, evaluated the complete ordered recurrence against 24 streamed weights and wrote each partial back. The window fits both depths and the 1024-op trace budget. Removing repeated activation checks and replacing eight sum transfers with one could save 20 ms if the locals stayed cheap. The ordinary and explicitly typed forms each logged 64 JIT compilation errors and blacklisting. The register allocation dump preceding an abort isn't evidence of executed code. The resident decoder (`ffold`) and 24-field weight spans (`rfold`) did compile the core, but spilled the activation bank, traversed weights across rows and paid for intermediate arrays. Reject. This differs from R3's k slabs, which still fetched activations inside each output tile.
* I tested whether the new range proof could make compact, source-order weight ownership viable without R4's persisted permutation. The decoder kept one-based `unpack` results, with bounded pitch and index (`frame`), separately bounded address fields (`fields`), or a common 384-feature address space (`literal`). The first two preserved source order. The last mapped the wide input to 384-feature runs during loading. They logged respectively 32/48/48 compilation errors and 32/16/16 overlong traces. A failed scratch generator for an unbounded control produced no valid comparison. Reject. Masking only the R4 panel address (`boundA`) cut 26 guards but didn't give a convincing independent gain. `proof1/4/6` controls measured 162.818/163.121/163.860 vs `proof2/3/5` 161.906/162.464/162.344. With the selected attention change it saved only .095 ms and the projection screen didn't confirm it. I dropped the mask.

The screening script used real layer-0 query, expansion and contraction weights, embedding rows at heights 4, 9, 6, 8, 33 and 128, and four copies of each input row's features for the wide direction. It checked every complete matrix hash against R4. An index `6 * sum(4*square + up + down)` at heights 4,9,6,6,9,8,33 estimates projection cost only. Record/list 125.92/147.72 vs 127.50/129.24 controls, same-width rows 132.89. Generator/chunked/local/interleaved 142.44/138.90/145.65/139.89 vs 127.75/130.27. Fiber local/resolved 123.20/126.02 vs 128.31/128.99. Stripes/spacers 145.96/147.56 vs 130.50/129.82. Ordinary/typed fold 4694/4722, compiled Fiber/record fold 166.59/181.13 vs R4 about 129. Bounded Fiber/panel alone 126.70/126.17 vs 126.47/127.61. The record trial's 128-token square/up/down took 3.088/11.813/11.768 vs R4 3.228/12.319/11.904. These screens weren't scored.

All representation experiments used the original 90,261,504-byte file with zero extra on-disk model bytes. In independent verification copies I reversed the address maps and compared F32 bytes for **all 36** projection tensors with the source, including the one-based decoder and all field layouts. The following are three fresh load medians in ms. Conversion is inside load. For records it starts **after** ordinary row decoding. For resident and compact decoders it includes decoding from the raw tensor bytes. Checks and reverse mapping ran separately.

| Representation | Conversion | Full load | Peak PHP bytes through load |
|---|---:|---:|---:|
| record / listrec | 228.496 / 157.092 | 403.607 / 329.461 | 220239440 / 421311992 |
| rfold | 200.573 | 370.095 | 236259872 |
| gen / gen_chunk | 181.568 / 239.675 | 196.676 / 255.229 | 314253984 / 336848024 |
| gen_loc / gen_inter | 226.428 / 213.668 | 241.365 / 228.864 | 326250456 / 326250488 |
| fiber_global / fiber_loc | 180.263 / 240.300 | 196.305 / 255.224 | 357490760 / 367111360 |
| unqualified Fiber / ffold | 182.086 / 172.594 | 197.512 / 188.570 | 357490592 / 357490592 |
| bounded | 174.567 | 190.261 | 314713152 |
| stripe / skew | 167.705 / 166.253 | 182.489 / 181.930 | 240416608 / 245738512 |
| frame / fields / literal | 145.718 / 148.260 / 148.697 | 161.159 / 164.015 / 164.482 | 259608136 / 259608152 / 259608232 |

### What survived

`P·V` and score calculation took about 2.93 and 2.66 ms on the primary input. Even eliminating both couldn't close the gap. I tested them after the three large projection designs failed because their work grows quadratically with sentence length.

`head` read the original V rows once per group of queries and wrote directly into joined contexts. Its generated recurrent updates failed JIT compilation. Bounding the head offset (`headbounded`) did not fix that. `rowhead` streamed each query's scores and normalized probabilities into one context row and also hit compilation errors. `whole` transposed all heads in a single `array_map`, for no gain. `directV` generated transposed V directly from the producer's completed sums. It added compilation and output costs, with no measurable steady benefit.

I reversed R4's assumption that avoiding head copies is always best. For long inputs the retained code extracts 32-wide Q and K, treats each key as a projection output and shares it across queries. It projects the largest multiple of 16, then computes any remaining keys with R4's `scores32`. It scales after the last addition and joins the scores **before** one masked softmax. P·V uses the same dense engine even below the former 128-term threshold. Its 32 outputs still exclude twelve-column kernels. No padding, dropped keys or changed reduction order. The existing fallback remains for other head sizes, short sequences, PHP before 8.4 and disabled, unavailable or restricted JIT status.

On real layer-0 attention, `both` took 4.415/9.268/15.446/21.730/57.035 ms at 33/64/97/128/256 tokens, vs adjacent R4 4.488/10.136/17.739/23.870/66.059 and 4.596/10.331/17.916/23.678/66.345. Using dense P·V even at six tokens (`bulkV`) or adding scores from 32 (`bulkBoth`) cost 448.486/453.961 ms cold vs 434.428/436.187 controls. The first consistent savings were at two head widths, so I kept the direct path below 64. In the full length ablation with the same panel proof, removing projected scores gave 147.037/316.287/743.242 ms, removing projected values 148.311/306.665/693.776, both enabled 144.750/308.542/697.619, R4 151.440/318.864/748.438. At 128 and above R4 already projected values. Only the scores path was new there.


### Full workload screens

| Trial | Steady median/p95 | vs pre-base/R4 | Load once | Peak bytes | Cold median |
|---|---:|---:|---:|---:|---:|
| record | 156.445/327.563 | 3.798/1.023 | 395.552 | 220443776 |  |
| listrec | 245.637/564.251 | 2.419/0.652 | 321.324 | 421516328 |  |
| gen | 180.942/186.608 | 3.284/0.885 | 195.279 | 343468176 |  |
| gen_chunk | 173.083/176.615 | 3.433/0.925 | 254.847 | 354065856 |  |
| fiber_global | 169.049/201.604 | 3.515/0.947 | 206.558 | 386704968 | 908.668 |
| fiber_loc | 166.327/376.406 | 3.572/0.963 | 271.002 | 386704896 | 1858.730 |
| stripe | 183.695/238.875 | 3.234/0.872 | 182.659 | 269565280 |  |
| skew | 182.930/240.206 | 3.248/0.875 | 181.079 | 274887184 |  |
| ffold | 278.748/291.814 | 2.131/0.574 | 180.790 | 385110840 |  |
| rfold | 279.886/796.525 | 2.123/0.572 | 359.573 | 236464208 |  |
| bounded | 171.848/195.044 | 3.457/0.932 | 189.769 | 345383912 |  |
| boundA | 160.233/163.366 | 3.708/0.999 | 170.125 | 327526608 |  |
| head | 174.662/179.917 | 3.402/0.917 | 172.421 | 327651920 |  |
| headbounded | 176.307/182.923 | 3.370/0.908 | 174.189 | 327652088 |  |
| whole | 160.994/165.320 | 3.690/0.995 | 184.647 | 328008344 |  |
| directV | 163.592/170.819 | 3.632/0.979 | 169.611 | 328097992 |  |
| rowhead | 185.679/204.549 | 3.200/0.862 | 171.612 | 327608000 |  |
| valueproj | 162.686/167.433 | 3.652/0.984 | 176.874 | 327526672 |  |
| scores | 162.554/168.369 | 3.655/0.985 | 171.077 | 327626656 |  |
| both | 162.144/167.469 | 3.664/0.987 | 167.545 | 327675488 |  |
| bulkV | 161.395/165.734 | 3.681/0.992 | 173.283 | 327526672 | 448.486 |
| bulkBoth | 161.024/166.788 | 3.690/0.994 | 165.485 | 327675488 | 453.961 |
| candproof | 162.783/166.876 | 3.650/0.984 | 168.882 | 327592208 | 439.068 |
| cand | 162.878/166.630 | 3.648/0.983 | 167.293 | 327592096 | 437.994 |

Ratios here use `pre-base` and `pre-r4`. Blank cold cells mean steady-only screens. Each used ten complete seven-input workloads after one warmup. `scores` and `valueproj` isolate each head change. `cand` removed the address proof from `candproof`. The final version also releases the value view at the end of each head. `ctrl*`, `near*`, `afterSkew`, `longControl` and `postR4*` are R4.

The two scored series each ran original, R1, R2, R3, verified R4 and final, in order. Each row uses ten samples. Steady excludes one complete warmup. Cold includes initialization and all three calls in each fresh process, excluding interpreter and autoloader startup. First is the median of load plus batch one **per process**. All times are ms. Median is the midpoint, nearest-rank p95 is the maximum, peak is max PHP allocation, not RSS. Throughput is 7000 divided by median ms, or 1000 for a single sentence. Historical denominators come from the preceding rounds. No averaging of comparisons or rounding before calculating ratios.

### Scored steady comparisons

| Run | Median/p95 | Sentences/s | Load | Peak PHP bytes | Batches 1/2/4 |
|---|---:|---:|---:|---:|---:|
| baseA | 601.480/619.427 | 11.64 | 250.787 | 339424136 | 32.641/120.195/447.671 |
| r1A | 258.574/262.399 | 27.07 | 173.564 | 329642944 | 14.955/50.663/193.165 |
| r2A | 235.047/238.878 | 29.78 | 169.487 | 327599216 | 13.857/46.335/174.747 |
| r3A | 177.807/181.710 | 39.37 | 175.230 | 327599312 | 11.017/34.562/132.116 |
| r4A | 163.049/165.566 | 42.93 | 172.138 | 327526512 | 10.470/31.935/120.510 |
| finalA | 162.829/166.513 | 42.99 | 170.566 | 327592064 | 10.470/31.539/120.598 |
| baseB | 609.187/614.826 | 11.49 | 252.893 | 339424136 | 33.109/122.002/454.144 |
| r1B | 260.865/289.574 | 26.83 | 171.657 | 329642944 | 15.520/51.054/194.634 |
| r2B | 235.786/240.030 | 29.69 | 170.203 | 327599216 | 13.928/46.670/175.323 |
| r3B | 178.332/186.290 | 39.25 | 172.192 | 327599312 | 11.210/34.946/132.321 |
| r4B | 163.757/167.247 | 42.75 | 169.035 | 327526512 | 10.694/31.940/120.728 |
| finalB | 164.174/182.161 | 42.64 | 175.223 | 327592064 | 10.591/31.880/121.010 |

### Fresh-process cold comparisons

| Run | Median/p95 | Sentences/s | Load | Peak PHP bytes | Batches 1/2/4 | First |
|---|---:|---:|---:|---:|---:|---:|
| baseA-cold | 920.777/938.379 | 7.60 | 251.047 | 339424168 | 73.228/146.180/452.475 | 323.438 |
| r1A-cold | 551.719/567.294 | 12.69 | 168.739 | 329642944 | 66.429/100.617/213.396 | 235.444 |
| r2A-cold | 487.473/501.503 | 14.36 | 171.360 | 327599216 | 57.002/75.788/182.229 | 228.912 |
| r3A-cold | 447.809/473.378 | 15.63 | 170.793 | 327599312 | 57.598/74.773/142.283 | 230.294 |
| r4A-cold | 441.060/447.489 | 15.87 | 172.320 | 327526512 | 56.492/78.455/133.516 | 229.136 |
| finalA-cold | 444.435/450.830 | 15.75 | 172.723 | 327592064 | 57.649/80.161/134.048 | 229.532 |
| baseB-cold | 932.068/941.800 | 7.51 | 254.520 | 339424168 | 73.897/147.343/455.897 | 328.443 |
| r1B-cold | 558.193/560.846 | 12.54 | 173.406 | 329642944 | 66.515/100.751/215.173 | 240.735 |
| r2B-cold | 490.249/500.513 | 14.28 | 171.641 | 327599216 | 57.611/76.458/183.065 | 229.508 |
| r3B-cold | 449.196/456.309 | 15.58 | 175.147 | 327599312 | 57.032/75.071/142.633 | 232.143 |
| r4B-cold | 445.028/449.285 | 15.73 | 173.452 | 327526512 | 57.155/79.104/134.450 | 231.170 |
| finalB-cold | 441.299/452.243 | 15.86 | 171.545 | 327592064 | 56.059/79.046/134.196 | 227.338 |

### Speedup and time saved

| Reference | Steady A | Steady B | Cold A | Cold B |
|---|---:|---:|---:|---:|
| Fresh base | 3.694×, 72.93% | 3.711×, 73.05% | 2.072×, 51.73% | 2.112×, 52.65% |
| Historical base | 3.577×, 72.04% | 3.638×, 72.51% | 2.032×, 50.79% | 2.084×, 52.02% |
| Fresh r1 | 1.588×, 37.03% | 1.589×, 37.07% | 1.241×, 19.45% | 1.265×, 20.94% |
| Historical r1 | 1.559×, 35.85% | 1.563×, 36.00% | 1.223×, 18.25% | 1.242×, 19.51% |
| Fresh r2 | 1.444×, 30.73% | 1.436×, 30.37% | 1.097×, 8.83% | 1.111×, 9.98% |
| Historical r2 | 1.450×, 31.05% | 1.445×, 30.81% | 1.111×, 9.99% | 1.122×, 10.91% |
| Fresh r3 | 1.092×, 8.42% | 1.086×, 7.94% | 1.008×, 0.75% | 1.018×, 1.76% |
| Historical r3 | 1.096×, 8.75% | 1.096×, 8.80% | 1.013×, 1.31% | 1.019×, 1.85% |
| Fresh r4 | 1.001×, 0.13% | 0.997×, -0.25% | 0.992×, -0.77% | 1.008×, 0.84% |
| Historical r4 | 1.008×, 0.83% | 1.005×, 0.47% | 1.010×, 1.01% | 1.028×, 2.74% |

A: 162.8285835 ms vs 150.3699219 ms fresh limit, 12.4586616 ms over it. Gap to 145.609: 17.2195835 ms, another 10.575% reduction.

B: 164.1737290 ms vs 152.2968020 ms fresh limit, 11.8769270 ms over it. Gap to 145.609: 18.5647290 ms, another 11.308% reduction.

### Single sentences, ascending length

| Run | Load once | 64 median/p95 | 128 median/p95 | 256 median/p95 | Sentences/s | Peak bytes |
|---|---:|---:|---:|---:|---:|---:|
| base | 248.520 | 519.067/540.557 | 1079.979/1082.094 | 2330.980/2342.167 | 1.93/0.93/0.43 | 339223928/344817400/367148536 |
| r1 | 183.774 | 232.637/255.202 | 490.368/493.078 | 1106.082/1133.078 | 4.30/2.04/0.90 | 334334888/344751912/367017512 |
| r2 | 181.167 | 211.532/236.146 | 440.243/441.996 | 1014.266/1043.444 | 4.73/2.27/0.99 | 330481688/336838384/351175664 |
| r3 | 177.725 | 165.685/192.628 | 345.387/346.075 | 811.304/827.738 | 6.04/2.90/1.23 | 330578552/336838480/351175760 |
| r4 | 171.880 | 151.326/176.194 | 319.462/321.176 | 748.141/751.239 | 6.61/3.13/1.34 | 330420120/336622872/350836936 |
| final | 170.127 | 145.209/168.637 | 309.530/311.153 | 700.513/724.983 | 6.89/3.23/1.43 | 330385080/336688424/350903184 |

### Interpreter only

| Run | Median/p95 | Sentences/s | Load | Peak PHP bytes | Batches 1/2/4 |
|---|---:|---:|---:|---:|---:|
| base-off | 6088.468/6113.462 | 1.15 | 247.865 | 339878720 | 324.479/1217.463/4544.895 |
| r1-off | 4237.002/4249.901 | 1.65 | 167.044 | 330245208 | 230.765/831.239/3174.897 |
| r2-off | 4190.438/4218.299 | 1.67 | 173.360 | 328244488 | 229.387/827.020/3130.832 |
| r3-off | 4170.853/4206.946 | 1.68 | 173.843 | 328268440 | 228.750/827.137/3116.429 |
| r4-off | 4177.515/4194.678 | 1.68 | 169.042 | 328213448 | 228.156/826.962/3123.708 |
| final-off | 4249.791/4303.722 | 1.65 | 171.641 | 328224120 | 233.341/842.570/3171.848 |

### Seven-input profiles, inclusive ms

| Stage | R4 | Final |
|---|---:|---:|
| Total | 161.146 | 165.054 |
| encode | 0.086 | 0.098 |
| Embedding | 1.269 | 1.271 |
| Attention | 58.229 | 59.634 |
| scores32 | 2.658 | 2.731 |
| softmaxRows | 1.719 | 1.746 |
| FeedForward | 99.791 | 101.859 |
| gelu | 9.059 | 9.309 |
| add | 1.824 | 1.861 |
| layerNorm | 2.843 | 2.858 |
| pool | 0.077 | 0.081 |
| apply | 0.018 | 0.020 |
| matmulTransposed | 137.481 | 140.395 |
| products | 140.138 | 143.130 |

### Projection breakdown in ms, square/up/down

| Scope | R4 | Final |
|---|---:|---:|
| All | 46.608/44.534/43.374 | 47.729/45.665/44.005 |
| Batch 1 | 3.239/3.125/2.863 | 3.304/3.172/2.928 |
| Batch 2 | 9.231/8.807/8.524 | 9.521/9.037/8.708 |
| Batch 4 | 34.002/32.570/31.914 | 34.738/33.377/32.378 |
| Height 9 | 27.160/26.184/25.747 | 27.874/26.773/26.122 |
| Height 8 | 4.915/4.683/4.523 | 5.015/4.815/4.608 |
| Height 6 | 10.933/10.496/10.086 | 11.188/10.737/10.302 |
| Height 4 | 3.207/3.119/2.856 | 3.269/3.165/2.917 |

r4: 3.583 ms copies, 86.96% product share.

final: 3.662 ms copies, 86.72% product share.

### Length reprofile, inclusive ms

| Run | Total | Attention | Scoring incl. scale | Softmax | P·V tile calls |
|---|---:|---:|---:|---:|---:|
| profLen-r4-64 | 152.328 | 62.724 | 7.381 | 4.261 | fallback |
| profLen-final-64 | 147.032 | 57.254 | 5.631 | 4.268 | 3.122 |
| profLen-r4-128 | 320.697 | 143.648 | 29.335 | 16.550 | 11.183 |
| profLen-final-128 | 311.398 | 133.720 | 18.862 | 15.833 | 10.945 |
| profLen-r4-256 | 751.170 | 400.646 | 119.247 | 64.130 | 43.090 |
| profLen-final-256 | 707.336 | 354.918 | 72.648 | 63.354 | 42.911 |

The long profiles time the whole new `projectScores32` call, including both slices, dot products and scaling. P·V tile time sums medians by dispatch height. These inclusive counters overlap. On 256 tokens the change saved 46.599 ms in score construction and 45.728 ms in attention. There was no corresponding opportunity on the seven short inputs. Final traces 62 and 81 kept R4's arithmetic, guard and transfer counts. In the separate mixed-length trace, the nine- and six-row kernels compiled, as did the cleanup loops. The three blacklisted side exits were at the V column loop and two dispatch decisions, not the dot-product loops.

### Regression checks and files

* The length medians fell 4.04%, 3.11% and 6.37% vs R4. A second adjacent check (`postR4` → `postFinal`) gave 151.460 → 146.791, 319.577 → 309.270 and 748.505 → 698.963 ms. No length hash changed. The largest peak increase was 66,248 bytes at 256. The primary peak rose 65,552 bytes, about 0.02%.
* The slowest final B sample spent 139.719 ms in batch four. Its p95 was 182.161 vs 167.247 for R4. A fresh R4/final/R4 sandwich measured steady median/p95 163.811/166.296, 163.969/168.263 and 163.448/171.839. The spike did not recur. Cold medians were 444.511/445.532/445.843. The final cold p95 of 465.044 still exceeded both controls at 449.932/451.943. No cold or tail-latency improvement claimed. No samples discarded.
* Without JIT the first median was 1.73% slower than R4. Repeating in reverse order gave `postFinal-off` 4171.626/4191.864 vs `postR4-off` 4179.592/4192.706. No repeatable interpreter gain or loss. All 1,570 stored samples matched the corresponding reference SHA256: 1,090 seven-sentence results and 160 per diagnostic length. All 157 labels have ten samples.
* After integration `composer test` passed 96 tests, 7,752 assertions, zero failures. `tests/fixtures/reference-embeddings.json` and `tests/fixtures/tokenizer-reference.json` were both absent. No Python parity claim. `composer accuracy` matched all 25 published scores to four decimals, max absolute error 4.9e-5, mean 2.0e-5. `composer benchmark` measured 5.43 ms per 16-token layer vs 5.31 before. It benchmarks its own sliced attention, not the new path.
* The Dense, Gelu and Attention32 filters each passed under CLI OPcache off, JIT off, restricted status and disabled status, respectively 134, 3,134 and 44 assertions per configuration. The lazy tall class remained unloaded for 4×48 and 9×32 products, loaded on 9×48 with JIT and stayed unloaded throughout without JIT. A separate R4/final comparison of little-endian doubles for real attention at 13 lengths, with no mask, irregular masking and last-key-only masking, plus cancellation at the final triple, matched `900defcc626fec218e9ef3997792702d8b99193c7b2851d180077ea16e34d42e` in all five configurations. Only PHP 8.4.23 was measured.
* R5 changes `src/Layers/Attention.php`, `tools/generate-dense.php` and generated `src/Tensor/DenseKernel.php`. The generator exposes the existing cached status check for use by attention. Regenerating twice produced identical SHA256 `7db2717f2ead3a0d109632f0a8843f9384370d70ad7bccd9e9cb006df092f47a` for DenseKernel and `b8700394ef6cb533082fed4983968da56f77c2f0fc1c4ac6abfd3c03cf6b8a22` for unchanged DenseTallKernel. Added exact head, mask, tail and cancellation coverage in `tests/Layers/LayersUnitTest.php` and `tests/Tensor/OperationsTest.php`. Other changes are this log, `docs/benchmarks/round4.patch` and `docs/benchmarks/round5.jsonl`. I compared the patched and regenerated R4 source with the verified snapshot. No changes to public signatures, tokenizer, positions, pooling, sentence order, weights, previous samples or inference script. No model conversion, extra disk weights or dependencies for the retained code.

### Reproduce round 5

Bash at the project root with the converted model, vendor autoloader and Herd 8.4.23 as above. These commands recreate the six comparison trees and write unlabeled JSON lines outside the checkout. The primary and diagnostic scripts run serially. For the original, use only the source and Composer manifest plus the exact same benchmark. The patches require three tests excluded from `git archive`.

```bash
set -eu
export XDEBUG_MODE=off
root=$PWD
rev=95b7c08eb8c676bae7af9dc18de61f9115ab0d91
d=$(mktemp -d)
for v in base r1 r2 r3 r4; do
    dir="$d/$v"; mkdir "$dir"
    git archive "$rev" src composer.json | tar -xf - -C "$dir"
    ln -s "$root/models" "$dir/models"
    if [ "$v" = base ]; then
        mkdir "$dir/tools"; cp tools/benchmark-inference.php "$dir/tools/"
    else
        mkdir -p "$dir/tests/Tensor" "$dir/tests/Layers"
        for f in Tensor/ActivationTest Tensor/OperationsTest Layers/LayersUnitTest; do
            git show "$rev:tests/$f.php" > "$dir/tests/$f.php"
        done
        (cd "$dir"
         for i in $(seq 1 "${v#r}"); do
             git apply "$root/docs/benchmarks/round$i.patch"
             php tools/generate-dense.php
         done)
    fi
    cmp "$dir/tools/benchmark-inference.php" tools/benchmark-inference.php
    (cd "$dir" && composer dump-autoload)
done
for i in 1 2; do
    php tools/generate-dense.php
    shasum -a 256 src/Tensor/Dense*Kernel.php > "$d/gen$i"
done
cmp "$d/gen1" "$d/gen2"
shasum -a 256 tools/benchmark-inference.php models/all-minilm-l6-v2/weights.bin \
    "$d"/r{1,2,3,4}/src/Tensor/Dense*Kernel.php src/Tensor/Dense*Kernel.php
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
sleep 3
p -r 'var_dump(PHP_VERSION,getenv("XDEBUG_MODE"),ini_get("opcache.jit_debug"),opcache_get_status(false)["jit"]);'
composer test
composer benchmark
composer accuracy
for mode in opcache.enable_cli=0 opcache.jit=off opcache.restrict_api=/nonexistent disable_functions=opcache_get_status; do
    for f in Dense Gelu Attention32; do p -d "$mode" tests/run.php "$f"; done
done
suite(){
    p tools/benchmark-inference.php > "$d/$1.jsonl"
    for i in {1..10}; do p tools/benchmark-inference.php --cold; done > "$d/$1-cold.jsonl"
}
for pair in A B; do
    for v in base r1 r2 r3 r4; do (cd "$d/$v" && suite "$v$pair"); done
    suite "final$pair"
done
for v in base r1 r2 r3 r4 final; do
    dir="$d/$v"; if [ "$v" = final ]; then dir=$root; fi
    (cd "$dir"
     p -r '
         require "vendor/autoload.php";
         $t=hrtime(true); $m=MinilmPhp\Model\MiniLM::load(getcwd()."/models/all-minilm-l6-v2");
         $load=(hrtime(true)-$t)/1e6;
         foreach ([64,128,256] as $n) {
             $s=str_repeat("word ",$n-2);
             if ($m->tokenizer()->encode($s)->length()!==$n) throw new Exception("length");
             for ($i=0;$i<=10;++$i) {
                 $t=hrtime(true); $r=$m->embed($s); $ms=(hrtime(true)-$t)/1e6;
                 if ($i) echo json_encode([$ms,$load,memory_get_peak_usage(),$n,0,0,hash("sha256",serialize($r))]),PHP_EOL;
             }
         }' > "$d/$v-long.jsonl"
     php -d memory_limit=1G -d opcache.enable_cli=0 -d opcache.jit=disable \
         tools/benchmark-inference.php > "$d/$v-off.jsonl")
done
for flag in 0x4003f001 0x8003f001; do
    (cd "$d/r4" && p -d opcache.jit_debug=$flag tools/benchmark-inference.php --cold > /dev/null 2> "$d/r4-$flag.ir")
    p -d opcache.jit_debug=$flag tools/benchmark-inference.php --cold > /dev/null 2> "$d/final-$flag.ir"
done
echo "$d"
```

For the independent byte comparison, create the following file in the same scratch directory. The R4 side uses its normal small-product dispatch for the cancellation inputs. Only the new side calls the internal dense entry point directly there. The real attention cases always run through `forward()`.

```bash
cat > "$d/check.php" <<'PHP'
<?php
declare(strict_types=1);
require getcwd().'/vendor/autoload.php';
use MinilmPhp\Tensor\{Matrix,Operations,DenseKernel};
use MinilmPhp\Layers\Attention;
use MinilmPhp\Model\ModelLoader;
$m=ModelLoader::load(getcwd().'/models/all-minilm-l6-v2',true);
$h=hash_init('sha256');
$a=Attention::fromLoader($m,0);
foreach([63,64,65,66,71,79,80,96,127,128,129,130,256] as $n){
    $x=$m->rowsMatrix('embeddings.word_embeddings.weight',range(200,199+$n));
    $mask=array_map(fn ($j)=> (int) ($j%3!==0),range(0,$n-1));
    $tail=array_fill(0,$n,0);$tail[$n-1]=1;
    foreach([null,$mask,$tail] as $pad){
        foreach($a->forward($x,$pad)->data as $r)hash_update($h,pack('e*',...$r));
    }
}
foreach([[64,32,64],[97,32,96],[64,64,32],[65,65,32],[66,66,32]] as [$n,$k,$m]){
    $start=$k-$k%3-3; $row=array_fill(0,$k,0.0); $row[$start-1]=9007199254740992.;$row[$start]=1.;$row[$start+1]=-$row[$start-1];$row[$start+2]=3.;$row[$k-1]+=0.5;
    $x=Matrix::fromRows(array_fill(0,$n,$row));$w=Matrix::fromRows(array_fill(0,$m,array_fill(0,$k,1.0)));
    $y=method_exists(DenseKernel::class,'jitEnabled')?DenseKernel::multiply($x,$w,array_fill(0,$m,0.0)):Operations::matmulTransposed($x,$w);
    foreach($y->data as $r)hash_update($h,pack('e*',...$r));
}
echo hash_final($h),PHP_EOL;
PHP
sleep 3
for dir in "$d/r4" "$root"; do
    (cd "$dir"
     p "$d/check.php"
     for mode in opcache.enable_cli=0 opcache.jit=off opcache.restrict_api=/nonexistent disable_functions=opcache_get_status; do
         p -d "$mode" "$d/check.php"
     done)
done
```

The [R5 samples](docs/benchmarks/round5.jsonl) use `[label,total_ms,load_ms,peak_bytes,batch1_ms,batch2_ms,batch4_ms,sha256]`. Prepend the file stem to each raw line, replacing `-long` with `-N` for length N. Length rows replace the batch fields with `[N,0,0]`. Profiles append the inclusive timer map. `profLen` is the separate instrumented length series. To check all stored outputs and recompute the primary score without rounding:

```bash
php -r '
    $hash = [
        0 => "3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57",
        64 => "aa629d564932ba6246c0e6841e1fe85630b942220c16a82a24e4a1ee981c48ed",
        128 => "3a60b88f8502fc67873896b47a7dcdfb4dba5f58ee2446fe931627179c2374b6",
        256 => "56edea9d4dff200d2c3e94237640fe7bb3929b3c3c8d147305de4dd536146493",
    ];
    $samples = $counts = [];
    foreach (file("docs/benchmarks/round5.jsonl") as $line) {
        $r=json_decode($line,true,512,JSON_THROW_ON_ERROR);
        $n=preg_match("/-(64|128|256)$/",$r[0],$m) ? (int)$m[1] : 0;
        if ($r[7]!==$hash[$n] || ($n && array_slice($r,4,3)!==[$n,0,0])) throw new Exception($line);
        $samples[$r[0]][]=$r[1]; $counts[$n]=($counts[$n]??0)+1;
    }
    foreach ($samples as $key=>$values) {
        if(count($values)!==10) throw new Exception($key);
        sort($values); $median[$key]=($values[4]+$values[5])/2;
    }
    print_r($counts);
    foreach (["A","B"] as $pair) {
        foreach (["base","r1","r2","r3","r4","final"] as $v) {
            if (!isset($median[$v.$pair],$median[$v.$pair."-cold"])) throw new Exception($v.$pair);
        }
        $ms=$median["final".$pair]; $speed=$median["base".$pair]/$ms;
        var_dump($pair,$ms,$speed,$ms<=145.609 && $speed>=4.00);
    }'
```

I ran the reconstruction from the original in a fresh directory, compared each reference source tree with its timed copy, then reran the byte comparison and sample checker above. The five reference trees matched. Both threshold checks returned false.

### Remaining gap

**4× INCOMPLETE.** The retained path needs at least 64 tokens. The longest scored sentence has 33, so the long-input gains cannot explain a primary speedup. The two fresh ratios were 3.694× and 3.711×. Against the historical originals they were 3.577× and 3.638×. The M4 ceiling still requires cutting 17.220 and 18.565 ms respectively, without raising cold cost or changing results.

The final instrumented workload spent 143.130 of 165.054 ms in products. Holding the other 21.924 ms fixed leaves 123.685 ms for products, about 1.157× faster. The tested representations reduced either address checks or sum traffic, but lost time to operand reloads, conversion, compilation or intermediate storage. This is evidence about these designs on this JIT, not an upper bound for PHP. Another attempt should first demonstrate a roughly 15% saving across all three real directions with compiled traces, including both six and nine rows, and no extra steady or cold allocation pass. A JIT that keeps several independent ordered sums in vector registers without fused multiply-add or reassociation would justify retesting. A native kernel would require explicit approval to leave pure PHP.


## Round 6: memory passed, cold and 256 tokens INCOMPLETE

The seven-input peak fell **85,388,200 bytes, or 26.07%**. Load through the first call fell by 31.696 and 33.460 ms. Cold A passed, but B missed by **0.0193955 ms**. Both 256-token runs improved by about 40 ms and still missed. The seven-input medians rose 0.11% and 0.54%, within the 2% limit. No steady speedup over R5 claimed.

| Gate, using unrounded values | A | B |
|---|---:|---:|
| Max of all steady and cold peaks <250,000,000 B | 242,203,464 PASS | 242,203,464 PASS |
| Cold <400 ms | 398.562417 PASS | 400.0193955 FAIL |
| 256 <650 ms | 662.011208 FAIL | 660.8130415 FAIL |
| Seven inputs ≤102% of fresh R5 | 164.1428545, +0.112% PASS | 164.481312, +0.541% PASS |
| 64 ≤102% of fresh R5 | 145.3247295, −0.569% PASS | 145.1310205, −0.472% PASS |
| 128 ≤102% of fresh R5 | 301.2640415, −3.106% PASS | 300.5196665, −3.419% PASS |
| Stretch: ≥4× and ≤145.609 ms | 3.7095× FAIL | 3.7130× FAIL |

### Recovery, inputs and controls

The handoff differed from the prompt. `git status --short --branch` showed `perf/minilm-inference` tracking `fork/perf/minilm-inference`, with the prompts, log and `docs/benchmarks/` untracked. `git rev-parse HEAD` was **3b16db0dfd3e9c1bf3f7a05ddb5ead2db3935c80**, a commit containing R5. Its parent `95b7c08eb8c676bae7af9dc18de61f9115ab0d91` is the original. Both R5 kernel hashes matched. No reset, branch or index changes. Before generating or editing I archived `git ls-files -co --exclude-standard -z` using Python tarfile, recorded SHA256 and permission bits for every file and verified two independent extractions, including all 97 paths, byte hashes and modes. Local recovery outside the checkout:

```bash
d=/tmp/mini6.bLpCGl
shasum -a 256 "$d/handoff.tar"  # 50803431b9f07122dd99f88a4c425fc1602c4c830b7b11f198238d09b0c043f6
r=$(mktemp -d); tar -xf "$d/handoff.tar" -C "$r"; echo "$r"
```

The archive is temporary. The R5 commit recovers the implementation and tests without it. Earlier prompts and samples are untouched. For the previous log take everything above this heading. Ignored model binaries and vendor files are separate. All experiments used isolated copies with their own Composer autoloaders. I verified the actual source paths. I initially missed the `models/source` link in scratch, which skipped three safetensor tests. After linking it, both the checkout and R5 passed 96 tests, 7,752 assertions, two optional skips. Composer benchmark 5.18 ms per layer, accuracy 25/25. `pre-base` steady/cold median 579.422/901.670 ms and `pre-r5` 158.791/428.917. Later controls ran slower. Only the final two paired series decide the gate.

Apple M4 Mac mini, Darwin 24.6 arm64, Herd PHP 8.4.23 NTS, `XDEBUG_MODE=off`, 1G, CLI OPcache, tracing JIT on, kind 5, opt level 4, flags 6, buffer 134217712, debug 0 except separate trace captures. Serial runs, at least three seconds after writing PHP. Homebrew has a PHP 8.5.0 executable but dyld aborts before `-v`: `/opt/homebrew/opt/net-snmp/lib/libnetsnmp.40.dylib` is missing. Only ABI 45 was present. No usable Herd 8.5. No installations, library substitutions or system changes. No 8.5 timing, JIT or parity result. Older PHP releases were not measured.

### Weight ownership and load

First I retained every non-word tensor separately. Deltas below are live PHP bytes, including small measurement overhead. Temporary is peak above the live result of one call, after resetting the diagnostic peak for each tensor. The word table stays on disk. This is separate from the scored process, which never resets its peak.

| Family | R5 live | Streamed live | R5 / new temporary |
|---|---:|---:|---:|
| 24 square | 114061024 | 80315104 | 606200 / 692920 |
| 6 up | 113984400 | 76701840 | 2387984 / 2771440 |
| 6 down | 85140560 | 76704080 | 2412560 / 2671312 |
| 62 vectors | 912784 | 912784 | 119032 / 119032 |
| token types | 25000 | 25000 | 16376 / 16376 |
| all positions | 6341056 | 6341056 if all requested | 884704 for eager matrix |

The three families accounted for 313.19 MB. Neither activation lifetime nor the largest 2.41 MB decoding temporary could explain a 77.6 MB saving. The measured array costs for 384/1536 floats were 12,344/36,920 B. For 3,072/12,288 they were 69,688/266,296 B. Before implementing, 48 arrays per tensor predicted `48*(24*69688 + 12*266296)` = about 234 MB, roughly 79 MB less. 48 is the least common multiple of the 12 and 16 output widths. Stream `s` holds complete rows `s, s+48, ...` in order. All columns in a tile share one segment offset. Unlike flat rows in R2 or R4's four-way permutation, no per-column pitch in the hot loop, no persisted conversion and no alternate file. Unlike R5's records and suspended decoders, only ordinary packed arrays and no resident execution frames. A tile never crosses a stream boundary.

The decoder reads one source tensor, unpacks only one stream's pieces at a time and merges them into their final zero-based array. It does not retain a logical matrix as well. `ModelLoader::matrix()`, `rows()`, `floats()` and `Matrix` still have their original semantics. The internal projection method returns a physical matrix. The layer factory opts in only for compatible shapes. A directly constructed layer always treats its input matrices as ordinary rows. The logical output count comes from the checked bias. A one-query path is needed because a direct encoder call can have fewer tokens than a tokenized sentence. The interpreter and pre-8.4 paths still use ordered single steps.

All layouts used the original **90,261,504-byte** weights file, no additional model bytes, zero offline conversion. Independent reverse mapping checked every one of 10,616,832 F32 values in the 36 matrices. Concatenated projection source SHA256 `db15c65c649638790db8306aebdc865704ee8a2aaf4c1a16a5038aa88c7feabb`. A separate decode and verification pass timed 156.776 ms inside the projection loader, excluding comparison. The full test repeats the row-by-row byte comparison. Native `f` is selected only if its representation of 1.0 matches little-endian `g`.

The screening input used layer-0 query, intermediate and output weights and biases, word rows 200 onward, repeating features four times for down. Seven calls per shape. The hash of serialized matrices in direction order, heights 4,9,6,8,33,128,256 within each direction, was `ca343c6e9e4f77132af3150af28ed37999b196c12aa491806d72fbd581bfaf8f` throughout. Examples of R5 → retained medians in ms, square/up/down: 4 rows .121/.474/.451 → .120/.492/.479, 9 rows .228/.876/.847 → .232/.881/.873, 128 rows 3.282/12.716/12.323 → 3.295/13.038/12.520, 256 rows 6.544/24.820/24.216 → 6.524/25.679/24.900. The storage win did not yield a projection speedup. I used the complete pipeline to assess the short-input cost.

| Storage screen | Decode incl. reads, independent check | Full load, cold median | Steady / cold | Peak B | Decision |
|---|---:|---:|---:|---:|---|
| `testlanes23511` | 163.757 | 178.636 | 163.718 / 399.032 | 248127072 | Concatenate F32 slices before unpacking and reindex once. Met space budget but slower loading. |
| `testmerge18997` | 159.005 | 165.786 | 161.807 / 386.116 | 248127072 | Let array_merge do the reindexing while constructing the stream. Keep. |
| `testone7399` | 153.025 | 164.665 | 162.154 / 383.049 | 248126944 | Retain one-based unpack arrays to save a pass. Scratch representation needs non-list rows, not worth breaking Matrix or adding another tensor type. |
| `testsplit19835` | 163.196 | 174.458 | 161.073 / 402.065 | 230890848 | Variable groups of 5/2/1 or 10/10/10/2 segments reduce allocator slack further. Extra dispatch and cold cost, reject. |
| `testindex26579` | 165.486 | 178.485 | 168.193 / 405.057 | 248127072 | Drive the loop by the absolute weight index to remove a shifted operand address. Failed the short gate. |

Adjacent R5 `testr59598`/`testr55188` 159.605/161.453 steady, 430.806/438.921 cold. `e-compact` joining byte slices via implode cost 407.299 cold. `quick-fast`/`quick2-fast` native F32 cold 397.539/397.719 vs 399.009/402.842 for `quick-cursor`/`quick2-cursor`, 12 alternating load-only medians 172.169 vs 173.483. Keep the portable format check, not a claim of large savings.

### GC, initialization and lifetime

A separate copy timed reads, unpack and reindexing with `hrtime(true)`. Approximate R5 / final ms: reads 6.78/6.59, row unpack 124.18/134.74, reindex or merge 26.98/21.66, Matrix construction .55/1.28, tokenizer construction 2.64/3.23. Final projection loader inclusive 163.78. Timers perturb load and include some deallocation. A separate cold probe of autoload plus PHP compilation measured DenseKernel 3.97/3.14, DenseTallKernel 3.31/2.61, Activation .64/.37, first GELU table 2.03/1.65, new lazy DenseAttentionKernel 1.65. The last class never loads on the seven inputs. These timings don't isolate compiler CPU time. For JIT and other first-use costs I compared first vs later batches, GC and changes in JIT buffer usage. R5 generated 10,400/112,332/254,612/342,272 bytes by load and batches 1/2/4, final 12,608/136,364/285,768/369,864. First-use overhead excluding measured GC was roughly 49–60 ms across three calls, not free even with smaller weights.

R5 `gc_status()` roots at those boundaries were 189/11050/20923/20952, runs 0/1/2/2, collector time 0/29.627/50.192/50.192 ms. The threshold rose from 10001 to 20001 and 30001. A control simply acquiring and releasing each retained weight row in turn, without doing any products, added 384 roots for the first R5 matrix and triggered a 28.24 ms collection by matrix 17. Releasing a local reference while the owner retains the row is sufficient. It isn't necessary to create a cycle. The same walk over streams added 48 initially and finished with 1804 roots and no collections. Real final roots 188/1924/1930/1956, zero collections. No global GC settings changed. The measured cold change already includes these effects, so don't add another 50 ms to it.

Load-only R5 live/peak/allocator-reserved/high-water RSS in a diagnostic: 324069696/324823720/327155712/355794944 B. Final 238272720/240858184/245366784/236797952 B. After the seven calls live 324302832/238914608, reserved 331350016/245366784, Darwin `getrusage()['ru_maxrss']` 365379584/245137408. Peak above loaded live was about 3.51/3.92 MB, including outputs, initializations and new position rows. RSS is process-wide and does not measure PHP allocations.

Four cycles of 4,7,9,2,13,17,64,6,33,128,3,5,11,8,256 tokens on one loaded instance left R5 live at 324265800 and final at 241637296 B at each cycle end. Roots stable at 21171 vs 2175, no further collections. Final RSS 276152320 to 276594688. The retained increase from short to long is the immutable position prefix, not cached inference. `lazy-demand`/`lazy2-demand` read only new position rows on growth, saving 5.92 MB for 33 tokens and roughly 2–4 ms at load. Cold 394.359/397.202 vs `lazy-fast`/`lazy2-fast` 397.426/397.590. Keep. Direct embedding calls through 512 positions and back matched the eager table. The isolated sequence 4,33,64,128,256,512,4,512 cost 27.224 vs 24.653 ms excluding load. A caller using all positions eventually pays for them. In contrast `reduce-tails` split the 1/2/3-query kernels into another lazy file for a predicted 1–2 ms saving. Cold 397.013/396.749 vs 398.598/398.298, but the first 7-token call then cost 27.89/26.09 vs 24.20/25.26. Reject the shifted work.

### Attention experiments and limits

R5 instrumented 256 tokens spent 19.663 ms scaling, 61.403 in softmax, and 40.808 in P · V. Avoiding the scaled copy, normalizing directly where the value projection reads each activation and avoiding a second panel copy had a plausible combined budget of 40–55 ms. Requiring exact output ruled out changing denominator order. Before performance comparisons I checked the sliced reference and R5 byte differential. On long unmasked inputs the retained code still forms the raw score matrix. It finds the maximum before multiplying by the positive scale, which preserves order. It separately scales the maximum and each score **before** subtraction. It stores shifted exponentials for only six queries, sums each row left to right and multiplies by its reciprocal before the V product. Repeating this multiply for two groups of 16 values costs less than writing and rereading normalized rows. The one or two inner tail entries are normalized before cleanup. Leftover queries use ordinary softmax. Masked inputs join all raw prefix and tail keys before the original scale and masked softmax. No cross-sentence work, normalization after the dot product, approximations or skipped keys.

| Screen, ms at 256 unless indicated | Prediction and result |
|---|---|
| `att-merge` 699.823 → `att-soft` 665.494 | Combine scale with shifted exp and avoid copy-on-write during normalization. Saved 34.329, short of 50. `att-softcopy` appending another row 678.448, `att-max` built-in max 679.167. Reject both. |
| `att-chunk` 671.845 | Keep only 54 query rows of scores, preserving all keys. Expected less traffic than `soft`, but smaller calls lost. A later six-query score-to-value handoff `headflow` 664.740/668.261 vs 667.211 control also lacked a repeatable gain. |
| `fuse` 659.240 | Integrate reciprocal multiplication with building P · V panels, saving a normalization pass. `screen-fuse` 660.283 vs calling a shared exponent helper `screen-lazy` 668.257. Keep fusion, test removing panel itself. |
| `screen-ff` 665.086, `screen-gel` 661.905 | Stream FFN through both projections or just expansion and GELU in bounded chunks. Neither beat 660.283. Applying GELU to flat consumer panels or having GELU emit panel order directly aimed to save the down-projection copy. `gel-flatgelu`/`gel-producer` 674.698/673.500 vs 661.317, steady 171.363/171.758 vs 163.400. Reject. |
| `screen-score` 726.767, `diag-fixed` 725.081 | Two leftover score terms used the generic cleanup loop. Fusing them into the score write or seeding the recurrence from the first two terms to eliminate cleanup both lost badly. |
| `diag-pair` 660.754, `diag-linked` 664.487, `diag-bound` 663.364 | Interleave queries at the exponential producer to share traversal, or expose bounded new stream addresses with and without panel bounds. Control `diag-fuse` 673.451 but earlier identical control 660.283. No reliable extra saving, drop. |
| `end-direct` 649.974, `end-packed` 654.272 vs `end-work` 666.378 | Consume normalized operands from local exponent rows or emit an interleaved exponential panel. Direct avoided the extra panel. Repeats 653.821/658.247 vs panel control 668.041. Keep direct, not a sub-650 claim. |
| `consume-candidate` 648.880 | Isolating the consumer in a lazy generated class also avoids compiling it on short inputs. Pre-sizing rows, overwriting a copied raw row, transferring the row variable earlier or normalizing key tails on each read cost 652.281/647.984/653.013/656.628. No repeatable benefit to complicating ownership. |
| `e-simple`/`e-softalone`/`e-heads` steady 163.778/163.528/163.706 | Try in-place normalization, separate unmasked softmax or collecting maxima during short score writes. Only 1.8 ms available. No consistent gain vs 162.099 R5. Keep the short arithmetic. |

In an integrated ablation before the interpreter and position changes, `ab-candidate`/`ab-repeat` measured 163.860/164.624 steady, 392.340/398.220 cold, 652.886/659.824 at 256. Removing the streams gave 164.533/447.074/658.651 and 327592184 peak. Removing the new context consumer gave 164.030/398.652/709.101. Removing four-row activation panels cost 11.324 ms for batch one vs 10.317/10.414, with 166.036 steady. R4 had rejected those panels, but the new stream offset means activation and weight indices are no longer identical. Without the change, `adj1/adj2/adj3` gave batch one 10.698/10.382/10.844 for candidate/R5/candidate. With it `rc-short` 10.453 vs 10.464 for R5. Keep. Separate stream cursors and a circular slot update in the JIT loop (`rc-shortsame`, `rc-shortcircular`) did not improve full latency consistently, 162.848/163.555 vs 163.094. An attempted alternative page generator stopped on a failed scratch replacement, no sample.

`firstGate-*` is the direct consumer before the fallback fix. Interpreter 4254.865 vs 4162.616 R5, +2.22%. Reverse checks 4246.847/4188.581/4244.843. In the single-step loop advance a second cursor instead of paying an offset addition and assignment on every term. `compareA-off`/`compareB-off`/`compareC-off` 4399.336/4222.305/4376.487 without/with/without. `cursor-off`/`check-r5-off`/`recursor-off` 4224.268/4218.232/4221.371. Kept it. `secondGate-*` also includes native F32 but still eager positions, cold 399.909/400.966, peak 248127232, 256 at 658.894/658.966. No intermediate series substitutes for the release.

### Profiles and compiler diagnostics

Separate copies with per-call `hrtime(true)` timers, ten measured requests. Each cell R5 → final in ms. The long lengths here are multiples of 16, so `scores32` tails cost zero. Timers are nested: do **not** add the whole head to its parts, or the three linear directions to attention. P · V on the new path is per-sample context less exponent preparation and the separate tail scale and softmax. It includes reciprocal reads and value cleanup. R5 P · V includes building its activation panel. R5 `projectScores32` alone was 5.253/17.862/69.182 including slices, dots and scale, not softmax or P · V. R6 `projectHead32` includes all these steps, 9.953/32.425/123.468.

| Stage | 64 | 128 | 256 |
|---|---:|---:|---:|
| Total | 141.073 → 144.892 | 301.461 → 299.261 | 684.650 → 658.321 |
| Square | 38.846 → 40.478 | 76.861 → 80.104 | 152.119 → 159.136 |
| Up | 37.344 → 39.136 | 73.800 → 77.263 | 145.761 → 152.559 |
| Down | 36.551 → 38.804 | 72.236 → 75.912 | 143.953 → 149.980 |
| Q/K extraction | .552 → .529 | 1.231 → 1.111 | 4.621 → 3.097 |
| Q · K directly through DenseKernel | 3.219 → 3.398 | 11.275 → 11.760 | 42.292 → 44.542 |
| Separate scale | 1.207 → .093 | 4.536 → .087 | 19.663 → .296 |
| Ordinary softmax | 4.034 → .292 | 15.418 → .281 | 61.403 → 1.062 |
| Fused max, scale, exp, sum and inner tails | 0 → 2.775 | 0 → 10.786 | 0 → 40.950 |
| V extraction | .519 → .571 | .974 → 1.025 | 2.104 → 2.034 |
| P · V | 3.010 → 2.640 | 10.489 → 8.285 | 40.808 → 33.377 |
| Concatenation | .302 → .340 | .927 → .674 | 1.578 → 1.808 |

The early R5 profile ran faster than the adjacent release controls. The later storage ablation and the two fresh comparisons are more informative than subtracting profiles taken over an hour apart. The instrumented short workload was 158.188 → 164.080, including 132.521 → 137.430 large products, 2.704 → 2.747 `scores32`, 1.805 → 1.821 softmax, 8.992 → 9.366 GELU. The 256-token profile used ordinary unmasked inputs. Mask validation and exact results were tested separately. No latency claim for padding.

Separate register-allocation and codegen captures, not hardware counters. Mixed 4,9,6,8,33,64,128,256-token runs: R5 traces 61/80 and release 67/87 compiled 324/288 ordered adds with 108/91 annotated stores. Counting the **whole trace** including entry and guards, not R5's loop-only count, 411/474 integer loads became 428/491, guards including negative 330/335 became 336/341. The value consumer trace 133 had 288 adds, 306 multiplies including 18 reciprocal products, 91 annotated stores. Nine reported exits went to its cleanup at line 359. Eight from 67 went to the cleanup at line 278. No compilation errors, overlong traces or blacklisted product loops. Blacklisted side exits were 17/6 in Attention and 90/6 and 177/3 in dispatch. Debug 1 alone printed no assembly.

### Final measurements

One complete discarded warmup, ten steady workloads, ten fresh CLI cold processes per version per letter, then a separate process per version and letter with one warmup and ten calls at each ascending length. Original → R5 → release. Interpreter separate. All serial. Midpoint median / nearest-rank p95 in ms, here maximum of ten. Throughput 7000/median, or 1000/median for single sentences. First is median of load + batch one per process. Cold excludes interpreter and autoloader startup, includes model loading, all three calls, JIT work, all position growth and GC. No rerun replaces a failed target.

| Steady | Median/p95 | Sentences/s | Load | Peak bytes | Batches 1/2/4 |
|---|---:|---:|---:|---:|---:|
| baseA | 608.887/610.350 | 11.50 | 261.263 | 339423864 | 33.123/121.804/453.898 |
| r5A | 163.959/168.170 | 42.69 | 178.541 | 327591664 | 10.534/32.037/120.971 |
| finalA | 164.143/168.728 | 42.65 | 175.838 | 242203464 | 10.252/32.225/121.653 |
| baseB | 610.723/613.744 | 11.46 | 274.682 | 339423864 | 33.138/122.203/455.528 |
| r5B | 163.596/167.391 | 42.79 | 177.769 | 327591664 | 10.503/32.066/120.995 |
| finalB | 164.481/168.736 | 42.56 | 174.976 | 242203464 | 10.340/32.175/121.943 |

| Cold | Median/p95 | Sentences/s | Load | Peak bytes | Batches 1/2/4 | First |
|---|---:|---:|---:|---:|---:|---:|
| baseA-cold | 941.150/945.996 | 7.44 | 261.322 | 339423896 | 74.452/147.727/456.858 | 336.464 |
| r5A-cold | 447.379/455.020 | 15.65 | 176.218 | 327591664 | 57.889/79.069/133.731 | 235.115 |
| finalA-cold | 398.562/406.725 | 17.56 | 170.411 | 242203464 | 32.153/60.737/135.309 | 203.419 |
| baseB-cold | 948.138/955.410 | 7.38 | 267.237 | 339423896 | 75.588/148.389/457.885 | 342.820 |
| r5B-cold | 451.207/457.235 | 15.51 | 179.011 | 327591664 | 57.737/79.357/134.078 | 237.807 |
| finalB-cold | 400.019/404.821 | 17.50 | 170.887 | 242203464 | 32.187/60.971/135.410 | 204.347 |

Single sentences, ascending length. Throughput and cumulative PHP peaks are in 64/128/256 order.

| Run | Load | 64 median/p95 | 128 median/p95 | 256 median/p95 | Sentences/s | Peak bytes |
|---|---:|---:|---:|---:|---:|---:|
| baseA | 260.946 | 529.258/554.513 | 1095.776/1095.935 | 2353.827/2355.300 | 1.89/0.91/0.42 | 339223656/344817096/367148232 |
| r5A | 176.270 | 146.157/168.681 | 310.922/312.211 | 701.055/705.807 | 6.84/3.22/1.43 | 330384680/336688024/350902784 |
| finalA | 172.509 | 145.325/146.267 | 301.264/303.427 | 662.011/664.259 | 6.88/3.32/1.51 | 245479832/252473880/266728216 |
| baseB | 269.806 | 529.249/553.687 | 1096.149/1097.523 | 2352.985/2356.410 | 1.89/0.91/0.42 | 339223656/344817096/367148232 |
| r5B | 173.918 | 145.820/169.146 | 311.157/311.549 | 701.941/707.515 | 6.86/3.21/1.42 | 330384680/336688024/350902784 |
| finalB | 168.766 | 145.131/145.433 | 300.520/303.857 | 660.813/662.733 | 6.89/3.33/1.51 | 245479832/252473880/266728216 |

| Interpreter only | Median/p95 | Sentences/s | Load | Peak bytes | Batches 1/2/4 |
|---|---:|---:|---:|---:|---:|
| base-off | 6141.401/6155.495 | 1.14 | 264.264 | 339878456 | 327.088/1224.325/4592.216 |
| r5-off | 4172.278/4193.857 | 1.68 | 178.003 | 328223712 | 228.365/826.041/3119.107 |
| final-off | 4227.176/4268.336 | 1.66 | 173.502 | 242951264 | 232.225/838.527/3155.771 |
| releaseCheck-off | 4212.439/4233.816 | 1.66 | 172.661 | 242951264 | 230.462/836.580/3142.737 |
| releaseCheckR5-off | 4165.234/4174.285 | 1.68 | 174.766 | 328223712 | 227.917/828.057/3107.497 |

Speedup is reference / release. Time saved is 100 × (1 − release / reference). Negative means slower.

| Reference | Steady A | Steady B | Cold A | Cold B |
|---|---:|---:|---:|---:|
| Fresh original | 3.7095×, 73.04% | 3.7130×, 73.07% | 2.3614×, 57.65% | 2.3702×, 57.81% |
| Historical original | 3.5484×, 71.82% | 3.6309×, 72.46% | 2.2661×, 55.87% | 2.2991×, 56.51% |
| Fresh R5 | .9989×, −.11% | .9946×, −.54% | 1.1225×, 10.91% | 1.1280×, 11.34% |
| Historical R5 | .9920×, −.81% | .9981×, −.19% | 1.1151×, 10.32% | 1.1032×, 9.35% |

Compared to R5 the 256-token medians fell 5.57/5.86%, peak fell 23.99%. All steady batch medians and both steady p95s stayed within 2% or improved. Cold batch four p95 increased 3.33% in A, .73% in B. The adjacent `nearR5`/`nearRelease`/`nearR5b` sandwich gave batch four cold p95 134.531/136.165/135.827, steady median/p95 163.329/167.113, 165.504/169.081, 163.090/167.363. Cold medians 446.766/397.266/449.849, 256 medians 699.827/661.154/700.517. This confirms the improvement but cannot turn cold B into a pass. Interpreter median rose 1.32% and 1.13% on reversal. Initial interpreter batch one/two p95 242.164/871.221 vs 231.186/832.569; repeat 232.131/840.015 vs 230.808/834.961. Small interpreter overhead remains. No claim of interpreter acceleration over R5.

### Verification and changed files

* `composer test` after integration: **102 passed, 29,490 assertions**, zero failures, two skips. Missing `tests/fixtures/reference-embeddings.json` and `tests/fixtures/tokenizer-reference.json`. No Python parity claim. `composer accuracy` again matched all 25 published similarities at four decimals, maximum absolute error 4.9e-5, mean 2.0e-5. `composer benchmark` 5.62 ms vs early 5.18. Nearby R5/release/R5 5.53/5.69/5.61. This synthetic tool uses ordinary matrices and sliced attention, not the encoder storage or new head path. The 1.4–2.9% difference from nearby controls is a cost on that diagnostic.
* Dense, Gelu, Attention32 and PositionPrefix tests passed in each of CLI OPcache off, JIT off, restricted API and disabled status function: 21,848/3,134/60/8 assertions per mode. Real layer and exact byte checks include cancellation at 2^53, negative zero, stream boundaries, 1-token inputs, irregular models, all triple remainders, partial key blocks, first/last-only masks, invalid masks, repeated model use and position growth. The independent R5 `check.php` from the preceding section matched `900defcc626fec218e9ef3997792702d8b99193c7b2851d180077ea16e34d42e` for both implementations in all five modes. It doesn't use the position loader. All kernels were unloaded immediately after loading the model. DenseTallKernel stayed unloaded for 4×48 and 9×32, loaded for 9×48 with JIT. DenseAttentionKernel loaded only on the long unmasked head call. Neither optional class loaded through normal inference with disabled, restricted or unavailable JIT.
* `src/Model/ModelLoader.php`, `src/Layers/{LinearProjections,Attention,FeedForward,Embedding}.php` implement streaming weights, attention and the position prefix. Updated memory comments in `src/Layers/Encoder.php` and `src/Model/MiniLM.php`. Only `tools/generate-dense.php` produces `src/Tensor/{DenseKernel,DenseTallKernel,DenseAttentionKernel}.php`. Two regenerations matched. Tests changed in `tests/Layers/{EncoderTest,LayersUnitTest}.php`, `tests/Model/WeightConverterTest.php`, `tests/Tensor/{OperationsTest,RealWeightsTest}.php`. No changes to model files, public signatures, tokenizer, pooling, sentence order, inference benchmark, Composer or PHP configuration.
* [Raw samples](docs/benchmarks/round6.jsonl) use `[label,total_ms,load_ms,peak_bytes,batch1_ms,batch2_ms,batch4_ms,sha256]`, `[N,0,0]` in place of batches for lengths. Profiles append the timer map in **nanoseconds**. 426 labels, ten records each. Checked 1,950 seven-input hashes and 770 at each length. Only `baseA/B`, `r5A/B`, `finalA/B` and their `-cold`, `-64`, `-128`, `-256` rows count for the gate. `firstGate` and `secondGate` are superseded complete comparisons. `profile-release` and `prof-r5`/`profLen-r5` are the profiles, `prof-final` an earlier direct consumer. The remaining labels are diagnostic trials and controls. Some scratch setup runs failed before inference, including a symlink duplication, an invalid scratch generator replacement, a trait missing `readonly`, and a filename containing the restrict_api slash. Fixed and reran. No failed setup output or debug timing scored.

```text
2dede00453eceea79eada424e78bfb0781b6782325a848152ada78b1b3aa4aef  weights.bin
066bdd58df331b87d0dc94e2894651b10cb749a4019164d6bce67fbb18f02ed8  tools/benchmark-inference.php
7db2717f2ead3a0d109632f0a8843f9384370d70ad7bccd9e9cb006df092f47a  R5 DenseKernel.php
b8700394ef6cb533082fed4983968da56f77c2f0fc1c4ac6abfd3c03cf6b8a22  R5 DenseTallKernel.php
643fa72efb285e3d922f59402d401376ddda86bc264188d89bd0892bff44e25a  DenseKernel.php
6a8c192f3e2de2812166bc6d6e2c9781445290f4b3b317dd3e2cb0bb6abd4b45  DenseTallKernel.php
5e0daf72b8b212ff0c54d17390eb646e0778ecfd568c33d39cf8c61ce40ecf02  DenseAttentionKernel.php
```

### Reproduce round 6

Bash at the modified root with the original converted model and Composer autoloader. Use Herd 8.4.23. This reconstructs the reference trees with private indices, not `git archive`. Files in `$d` are unlabeled. Prepend the filename to each row, using `-N` instead of `-long` for lengths. The elapsed times of diagnostic copies are not used here.

```bash
set -eu
export XDEBUG_MODE=off
root=$PWD; d=$(mktemp -d)
for v in base r5; do
    rev=95b7c08eb8c676bae7af9dc18de61f9115ab0d91
    if [ "$v" = r5 ]; then rev=3b16db0dfd3e9c1bf3f7a05ddb5ead2db3935c80; fi
    (export GIT_INDEX_FILE="$d/$v.index"; git read-tree "$rev"; git checkout-index --all --prefix="$d/$v/")
    ln -s "$root/models/all-minilm-l6-v2/weights.bin" "$d/$v/models/all-minilm-l6-v2/weights.bin"
    ln -s "$root/models/source" "$d/$v/models/source"
    if [ "$v" = base ]; then cp tools/benchmark-inference.php "$d/base/tools/"; fi
    cmp tools/benchmark-inference.php "$d/$v/tools/benchmark-inference.php"
    (cd "$d/$v"; composer dump-autoload)
done
for i in 1 2; do
    php tools/generate-dense.php
    shasum -a 256 src/Tensor/Dense*Kernel.php > "$d/k$i"
done
cmp "$d/k1" "$d/k2"
shasum -a 256 models/all-minilm-l6-v2/weights.bin tools/benchmark-inference.php \
    "$d"/r5/src/Tensor/Dense*Kernel.php src/Tensor/Dense*Kernel.php
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
sleep 3
p -r 'var_dump(PHP_VERSION,getenv("XDEBUG_MODE"),ini_get("opcache.jit_debug"),opcache_get_status(false)["jit"]);'
for dir in "$d/r5" "$root"; do (cd "$dir"; composer test; composer benchmark; composer accuracy); done
for opt in opcache.enable_cli=0 opcache.jit=off opcache.restrict_api=/nonexistent disable_functions=opcache_get_status; do
    for f in Dense Gelu Attention32 PositionPrefix; do p -d "$opt" tests/run.php "$f"; done
done
suite(){
    p tools/benchmark-inference.php > "$d/$1"
    for i in {1..10}; do p tools/benchmark-inference.php --cold; done > "$d/$1-cold"
    p -r '
        require "vendor/autoload.php";
        $t=hrtime(true); $m=MinilmPhp\Model\MiniLM::load(getcwd()."/models/all-minilm-l6-v2");
        $load=(hrtime(true)-$t)/1e6;
        foreach ([64,128,256] as $n) {
            $s=str_repeat("word ",$n-2);
            if ($m->tokenizer()->encode($s)->length()!==$n) throw new Exception("length");
            for ($i=0;$i<=10;++$i) {
                $t=hrtime(true); $r=$m->embed($s); $ms=(hrtime(true)-$t)/1e6;
                if ($i) echo json_encode([$ms,$load,memory_get_peak_usage(),$n,0,0,hash("sha256",serialize($r))]),PHP_EOL;
            }
        }' > "$d/$1-long"
}
for pair in A B; do
    (cd "$d/base"; suite "base$pair")
    (cd "$d/r5"; suite "r5$pair")
    suite "final$pair"
done
for v in base r5 final; do
    dir="$d/$v"; if [ "$v" = final ]; then dir=$root; fi
    (cd "$dir"; php -d memory_limit=1G -d opcache.enable_cli=0 -d opcache.jit=disable tools/benchmark-inference.php > "$d/$v-off")
done
for flag in 0x4003f001 0x8003f001; do
    for dir in "$d/r5" "$root"; do
        (cd "$dir"; p -d opcache.jit_debug=$flag -r 'require "vendor/autoload.php";
            $m=MinilmPhp\Model\MiniLM::load("models/all-minilm-l6-v2");
            foreach([4,9,6,8,33,64,128,256] as $n)$m->embed(str_repeat("word ",$n-2));' 2> "$d/${dir##*/}-$flag.ir")
    done
done
echo "$d"
```

Use the `check.php` heredoc in "Reproduce round 5" with `$d/r5` replacing `$d/r4` in the loop over directories. To verify the stored measurements independently:

```bash
php -r '
$hash=[0=>"3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57",
64=>"aa629d564932ba6246c0e6841e1fe85630b942220c16a82a24e4a1ee981c48ed",
128=>"3a60b88f8502fc67873896b47a7dcdfb4dba5f58ee2446fe931627179c2374b6",
256=>"56edea9d4dff200d2c3e94237640fe7bb3929b3c3c8d147305de4dd536146493"];
$t=$p=$counts=[];
foreach(file("docs/benchmarks/round6.jsonl") as $line){
    $r=json_decode($line,true,512,JSON_THROW_ON_ERROR);
    $n=preg_match("/-(64|128|256)$/",$r[0],$m)?(int)$m[1]:0;
    if($r[7]!==$hash[$n] || ($n && array_slice($r,4,3)!==[$n,0,0])) throw new Exception($line);
    $t[$r[0]][]=$r[1]; $p[$r[0]]=max($p[$r[0]]??0,$r[3]); $counts[$n]=($counts[$n]??0)+1;
}
foreach($t as $key=>$a){if(count($a)!==10)throw new Exception($key);sort($a);$med[$key]=($a[4]+$a[5])/2;}
print_r($counts);
foreach(["A","B"] as $i){
    $f="final$i"; $r="r5$i"; $speed=$med["base$i"]/$med[$f];
    var_dump($i,max($p[$f],$p["$f-cold"])<250000000,$med["$f-cold"]<400,$med["$f-256"]<650);
    foreach(["","-64","-128"] as $suffix)var_dump($med[$f.$suffix]<=1.02*$med[$r.$suffix]);
    var_dump($speed,$speed>=4 && $med[$f]<=145.609);
}'
```

### Remaining gap

**Cold INCOMPLETE.** The B miss is far smaller than process scatter. B still used 170.887 ms to load and about 229 ms for the first workload. The profile put 134.74 ms in unpack and 21.66 in merge. There was no early collection left to remove. Avoiding reindexing with one-based storage did not give a reproducible margin large enough to warrant another internal representation. Moving compilation of the tail methods to the next request was not a solution. A decoder with measured lower total read, widen and reindex time, or less first-use JIT compilation across varied requests, would justify another attempt.

**256 INCOMPLETE.** A and B still need 12.011208 and 10.8130415 ms. The 648–650 ms screens did not reproduce. The final profile spent 461.731 ms on linear projections, 44.542 on scores and 75.709 in the whole softmax/value consumer. Removing 12 ms would need about 2.6% less large-projection time or 16% less consumer time. The 40.950 ms exponent stage includes max, ordered denominator and tail preparation. A separate warmed PHP file replaying 72 × 256 rows of 256 values took 24.7–25.4 ms just to evaluate and sum shifted exponentials, 36.7–37.4 when retaining them, before finding maxima. This is a diagnostic, not a lower bound. The stage still needs each exponential after the denominator becomes known. Neither revisiting raw rows nor a second panel helped. A way to retain these values with fewer PHP array writes, or a JIT change that removes checks across streams without spilling operands, merits testing.

**4× INCOMPLETE.** The medians exceeded 145.609 by 18.534 and 18.872 ms. The new attention consumer applies only to long sequences. No design demonstrated a credible 19 ms saving on the seven inputs, so I did not reopen scalar tile or unroll searches. These are limits observed on this runtime, not a proof about PHP. Native acceleration would require separate approval.

## Round 7: both targets passed

Paired F32 decoding cut cold load. Smaller blocks of complete projection rows cut retained PHP memory. Neither change alone passed both gates. The inference loop still accumulates from the bias in the original order. No conversion, sidecar or deferred decoding.

### Final comparisons against the R6 working tree

Times in ms, R6 → R7. Change is R7 minus R6, relative to R6. The comparisons use unrounded midpoint medians and the maximum PHP peak across all 20 short samples per version per comparison. No scored peak reset. A ran R6 then R7, B ran R7 then R6.

| Gate | A | B |
|---|---|---|
| Cold <375 | 388.8653535 → 358.3345005, −30.530853, −7.85% PASS | 396.2432915 → 359.9843745, −36.258917, −9.15% PASS |
| Peak <225,000,000 B | 242203488 → 221118048, −21085440, −8.71% PASS | 242203488 → 221118048, −21085440, −8.71% PASS |
| Steady ≤102% | 161.795896 → 161.6242085, −0.172, −0.11% PASS | 164.2886245 → 162.3378335, −1.951, −1.19% PASS |
| 64 ≤102% | 142.413938 → 142.3938125, −0.020, −0.01% PASS | 144.941354 → 142.9352915, −2.006, −1.38% PASS |
| 128 ≤102% | 296.804417 → 299.388292, +2.584, +0.87% PASS | 299.955021 → 298.476667, −1.478, −0.49% PASS |
| 256 ≤102% | 653.057583 → 656.044271, +2.987, +0.46% PASS | 660.7580415 → 658.76425, −1.994, −0.30% PASS |

No missed R7 gates. The fresh R6 controls were faster than the historical 398.562/400.019 cold. Against those historical values the reductions are 40.228/40.035 ms. Use the fresh comparisons for attribution. The R6 peak differed from history by 24 bytes. I would not claim a steady speedup.

Each time pair below is median/p95. Nearest-rank p95 is the maximum of ten. Cold includes load and the first seven inputs. First is the per-process sum of load and batch one, not the sum of medians. Steady excludes one complete warmup. Each cold observation started a new CLI process. Interpreter-only is separate.

| Run | Total | Load | Batch 1 | Batch 2 | Batch 4 | First |
|---|---:|---:|---:|---:|---:|---:|
| r6A | 161.796/164.576 | 162.506 | 10.268/11.009 | 31.594/32.601 | 119.857/121.433 | |
| r7A | 161.624/164.091 | 140.864 | 9.872/10.915 | 31.380/32.617 | 120.335/121.982 | |
| r7B | 162.338/165.201 | 139.279 | 9.908/10.721 | 31.617/32.485 | 120.682/121.994 | |
| r6B | 164.289/167.127 | 170.406 | 10.355/11.337 | 32.065/32.969 | 121.492/122.819 | |
| r6A-cold | 388.865/393.476 | 164.730/170.507 | 30.935/33.925 | 59.571/61.500 | 132.051/133.083 | 196.224/201.459 |
| r7A-cold | 358.335/361.615 | 137.941/139.815 | 29.650/31.255 | 57.685/58.772 | 133.264/134.480 | 167.481/170.342 |
| r7B-cold | 359.984/364.954 | 138.163/141.085 | 29.626/31.964 | 57.945/59.279 | 133.972/135.624 | 167.764/173.049 |
| r6B-cold | 396.243/402.915 | 168.416/173.806 | 31.810/33.459 | 59.946/63.355 | 134.621/136.053 | 200.246/207.265 |
| r6-off | 4247.332/4266.996 | 167.501 | 233.171/234.919 | 842.458/845.674 | 3174.191/3193.401 | |
| r7-off | 4220.454/4229.626 | 163.096 | 230.548/232.833 | 837.149/840.628 | 3152.667/3160.336 | |

Load alone fell 26.789/30.252 ms, 16.26/17.96%. First fell 28.743/32.482 ms, 14.65/16.22%. Interpreter median −0.63%, peak 242951288 → 221883080 B. Long inputs ran in separate processes, in ascending order, with one warmup and ten measured calls at each length. Long peaks are cumulative, outside the seven-input gate.

| Run | Load | 64 | 128 | 256 | Peak B at 64/128/256 |
|---|---:|---:|---:|---:|---:|
| r6A | 168.250 | 142.414/143.953 | 296.804/299.347 | 653.058/654.978 | 245479856/252473904/266728240 |
| r7A | 139.748 | 142.394/144.135 | 299.388/301.063 | 656.044/659.797 | 224389152/231402960/245682896 |
| r7B | 138.634 | 142.935/144.690 | 298.477/327.915 | 658.764/660.030 | 224389152/231402960/245682896 |
| r6B | 168.553 | 144.941/145.671 | 299.955/304.367 | 660.758/662.921 | 245479856/252473904/266728240 |

The sixth 128-token B sample took 327.915458 ms, +7.74% p95. The other nine were ≤303.380. Adjacent R6/R7/R6 controls with the same 64 then 128 sequence gave 128 median/p95 301.343/302.437, 299.888/302.225, 301.994/302.870. Not repeatable. The original B observation stays in the score. No other final batch or workload p95 slowdown above 2%.

### Where the time and bytes went

I reviewed R2's flat layouts, R4's quad and pages, R5's records, suspended decoders and address proofs, and R6's complete storage, GC and reproduction notes. Those designs either lost tracing, added conversion or tried to fix inference rather than loading. No repeats. R6 already had zero early collections. Its historical 21.66 ms merge cost alone could not cover 23.56/25.02 ms. I measured before changing the decoder.

Diagnostic copies only, ten fresh processes. Median ms for all 36 projections. Inclusive covers reading through construction. The remaining columns time disjoint regions via `hrtime(true)`. Loop setup, checks and timer overhead remain in inclusive. Separate medians need not add. Release includes dropping the pieces or integer pairs and the raw bytes. Profiles explicitly separated temporaries for timing, not for scoring.

| Profile | Inclusive | Read | Slice/join | unpack | Widen/write | Merge | Objects | Release |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| prof-r6 | 154.428 | 5.912 | 0 | 126.571 | included in unpack | 15.958 | .212 | 5.686 |
| prof-one | 153.429 | 5.902 | 3.128 | 143.903 | included in unpack | 0 | .097 | .326 |
| prof-r7 | 127.808 | 5.528 | 2.754 | 67.253 | 47.547 | 0 | .683 | 2.610 |

Family inclusive ms, square/up/down: 51.120/50.630/52.711 → 43.540/42.502/41.515. `prof-r7` saw no exceptional stream in the model. Remaining measured cost is mainly the 5,308,416 integer decodes and 10,616,832 exact widenings and writes. About 220 ms of cold time followed model load. No work moved into inference.

Capacity measurements on this runtime, bytes per zero-based packed array including header: 384 → 12344, 768 → 20536, 1536 or 1920 → 36920, 3072 or 3840 → 69688, 7680 or 8064 → 135224, 12288 → 266296. One-based unpack uses the same space here but jumps at 512/1024/2048/4096/8192 rather than just above those lengths. Measured by holding each array across `memory_get_usage()` calls, comparing `unpack` with `array_values`.

* R6 prediction: 48 × (24 × 69688 + 12 × 266296) = 233667072 B for the stream arrays alone. 18,432 row unpacks, 1,728 merges, one tensor of up to 2359296 raw bytes and one stream's temporary decoded rows. A direct stream would use 1,728 unpacks, 18,432 slices, 42467328 bytes of useful F32 data assembled, at most 49152 bytes per joined stream, no retained saving.
* Splitting squares 5/2/1 costs 69800 instead of 69688 B per stream, plus dispatch. Leave their eight segments together. R6's other split of 10/10/10/2 on up plus 5/2/1 on down predicts 216052992 B with squares intact. Instead fit 21/10/1 × 384 and 5/2/1 × 1536 into the 8192 and 4096 steps and smaller tails. Predicted 212497920 B, saving 21169152 B before metadata, enough for the required 17203465. No tile crosses a block. The factory chooses storage explicitly. An ordinary 48-row Matrix never selects it.
* Final: 60 block reads, 18,432 row slices, 2,880 pair unpacks and zero merges on this model. Largest block 1548288 raw bytes, largest joined stream 32256 bytes, at most 4032 transient integer slots plus array slack. Write each widened value once to its final zero-based stream. No tensor-sized decoded copy. `projection()` still returns a single physical Matrix. The encoder retains `ProjectionBlocks` and references its first Matrix through the existing constructor. Directory entries repeat object references only. The generated code selects the block and common offset outside the reduction. No new operation inside the multiply loop.

Separate diagnostic retaining projections in family order, resetting the diagnostic peak before each tensor only. Live is family growth, temporary is maximum peak above the live result. Reservation and high-water RSS are cumulative at family end. Bytes include small probe and class costs. A large block can be freed before the final smaller block, so temporary above final live is not the largest read.

| Family | R6 → R7 live | R6 → R7 temporary | R6 → R7 reserved | R6 → R7 RSS |
|---|---:|---:|---:|---:|
| Square | 80323928 → 80349832 | 787072 → 703816 | 83886080 → 83886080 | 106283008 → 106364928 |
| Up | 76701840 → 62604528 | 2771440 → 199352 | 169869312 → 146800640 | 169803776 → 169148416 |
| Down | 76702480 → 69677296 | 2671312 → 327312 | 255852544 → 216006656 | 231145472 → 238321664 |

Full-model diagnostic at load, R6 → R7: live 238273504 → 217247040 B, peak 240860784 → 217388568, reserved 245366784 → 220200960. After batches 1/2/4, live 238954136 → 217862136, reserved 247463936 → 224395264. **Process RSS increased**: Darwin `getrusage()['ru_maxrss']` at load 236683264 → 242171904 and after batch four 245301248 → 253100032. Less PHP allocation does not imply less resident memory. The reduction mostly removes unused capacity, not live float slots. There is no RSS win to claim.

`gc_status()` roots at load and after batches 1/2/4: 188/1925/1933/1962 → 365/3246/3254/3283. Runs and collector time stayed zero. Four cycles on one model of 4,7,9,2,13,17,64,6,33,128,3,5,11,8,256 tokens ended at 241714528 → 220622608 live B and 2185 → 3506 roots on every cycle. No collections, no repeated growth, same serialized cycle SHA256 `298b7a849f43fc88ca2d50a482c0bba025a87ebc7953faf9c857396e9d600680`. The first growth includes normal lazy positions. No weight reads after load.

### Experiments and decisions

The short screens below use ten steady and ten cold samples unless noted. Reject any result with changed bytes, repeated inference cost above 2%, a material loss on the other main goal or complexity for a noise-level gain. Only A and B decide the release.

| Trial and prediction | Observation and decision |
|---|---|
| `pre-one`: save up to 21.6 ms of merge and cleanup less byte assembly. Resolve index 1 once per tile. | Load 160.811 vs `pre-r6` 161.198, cold 380.899 vs 378.099, peak 242280400 vs 242203488. Larger unpack calls consumed the saving. Reject. Keys ran 1…3072 or 1…12288. Forcing a diagnostic copy on write cost exactly 69688/266296 B, consistent with packed storage. No reindex on read. Assembly included in timing. Temporary above live 663472/2429104/2429104 B. |
| `test-split`: avoid R6's extra small square allocations and per-block dispatch. Precompute slot/offset per group; predict 17.61 MB saving. `test-ff` fits 21 instead of 10 first, predicts 21.17 MB. | Split cold/peak 380.489/224749328. FF 380.858/221194176. Both still merging, both miss cold. Keep FF grouping. `test-oneseq` combines direct one-based and FF, 376.132/221194272. Insufficient cold margin. `test-r6` 389.012/242203488. |
| Reduce unpack key cost. PHP [8.4.23 pack.c](https://github.com/php/php-src/blob/php-8.4.23/ext/standard/pack.c) constructs numbered keys per value. Shorter counters could save a few ms. Pairing should save roughly half the 126.6 ms if widening stays below 40–50 ms. | Three-process projection-only medians including block reads: row chunks of 48/64/96/128/192/384 floats 155.94/157.19/150.09/157.17/152.78/149.72 ms. Direct `f*`/`g*`/explicit count 151.59/151.30/150.31. Reindexing `f*` 166.54. No reliable chunk win. Native paired `Q*` with checks 124.58. Unchecked normal-only timing control 122.43, invalid for general input, discarded. Use little-endian `P*` with checks. |
| `compare-pair`: test pair decoding alone in R6 streams. `compare-pairff`: add capacity blocks. | Against `compare-r6` 384.048 cold, pair 357.063 but peak 242216288. Combined 356.594/221207024. Keep both mechanisms. The interpreter took 358.255 ms just to load with forced pairs vs 136.398 JIT. Reject unconditional use. Interpreter `g*` plus `array_values` load 166.363 vs 157.719 R6 over seven loads, so keep row unpack/merge for fallback, 158.303. |
| `separate-test`: avoid generated access changes by invoking the old kernel per block. Expect similar cost only if extra panel and concatenation work is negligible. | Steady 163.241 vs `reverse-ff` 158.292 and `reverse-r6` 160.347. Reject. |
| `init-rc`: avoid square directories, predict no material inference penalty. | Cold batch two 62.894 vs 58.297 R6. `check-rc-22723`/`check-pairff-22218`/`check-rc-12451` 63.050/57.145/63.706. Reject mixed addressing. `un-uniform` uses directories for every projection, 55.891 vs `un-r6` 58.381. `un-dir` flattened references to avoid an object lookup, steady 159.054 vs uniform 157.579 and 111248 more peak bytes. Keep uniform. `build` checks shared factory wiring. |

Real layer-0 projection screens used query, intermediate and output weights, biases and embedding rows starting at 200. Repeated the input features four times for down. Seven calls per shape, heights 4,9,6,8,33,128,256 in each direction. The concatenated serialized Matrix hash matched fresh R6 `0b52fa6c6de11f9c89ceffdd2d2aadee8a2296478711632424801aa3e3a20b67`. Example R6 → release square/up/down ms: height 4 .120/.498/.463 → .112/.464/.460, 9 .231/.874/.868 → .213/.866/.853, 128 3.284/12.857/12.534 → 3.222/12.736/12.335, 256 6.569/25.538/24.685 → 6.444/24.795/24.185. These are screens, not the score.

Ablations used the integrated generator and directory. `ab-nopair` forced the fallback. The other three set block size to all remaining segments for the indicated families. Removing the decoder should lose the cold gain, removing either split should miss memory. Both predictions held.

| Label | Load in cold | Cold | Steady | Peak B |
|---|---:|---:|---:|---:|
| ab-final | 134.768 | 351.607 | 158.528 | 221118048 |
| ab-nopair | 163.947 | 383.234 | 160.535 | 221105312 |
| ab-noblocks | 137.399 | 360.809 | 161.389 | 242252944 |
| ab-noup | 140.734 | 363.816 | 162.205 | 235224352 |
| ab-nodown | 136.254 | 357.277 | 161.870 | 228146512 |
| ab-r6 | 166.075 | 390.255 | 163.277 | 242203488 |

### Verification and recovery

Before edits `git status --short --branch` showed the dirty R6 handoff on `perf/minilm-inference` tracking `fork/perf/minilm-inference`. `git rev-parse HEAD` returned R5 `3b16db0dfd3e9c1bf3f7a05ddb5ead2db3935c80`. I copied all 101 paths from `git ls-files -co --exclude-standard -z` outside the checkout and verified relative paths, modes and SHA256s, including untracked files. Verified the same manifest again before integration. The original snapshot and a portable tar made from it are local, temporary recovery copies. The portable archive omits macOS AppleDouble entries. Its extracted tree matches the snapshot. Restore to a new directory, not over the checkout:

```bash
d=/tmp/minilm-r7.r36UrOLy
shasum -a 256 "$d/r6-portable.tar.gz" "$d/manifest.json"
# 413ba498d74c7dfba3474543063bbe4b95f4abe36ed71724963e7d2be074f919
# 8f05f0ec25dfe885f8b34f92b8e469c81fd3beb90188ec7de076115af5f1959e
restore=$(mktemp -d); tar -xf "$d/r6-portable.tar.gz" -C "$restore"; echo "$restore"
```

Herd PHP 8.4.23 NTS, Apple M4 Mac mini, Darwin 24.6 arm64. JIT enabled and on, kind 5, opt level 4, flags 6, buffer 134217712, debug 0. Separate debug-only captures with the R6 flags showed a compiled `decodePairs` loop and no compilation error or overlong trace. Serial timings, `XDEBUG_MODE=off`, 1G, CLI OPcache, 128M tracing JIT, ≥3 s after PHP writes. No configuration files changed. 8.2/8.3 not measured. They use the original single-step products and row decoder, as do disabled or inaccessible JIT and 32-bit decoders. Odd streams also use row decoding. Non-normal halves take the little-endian F32 fallback for the stream. The normal path uses a 24-bit integer times an exact signed power of two; no reduced precision.

* `composer test` before 102 passed, 29490 assertions; after 107 passed, 57321 assertions. Two skips in each: absent `tests/fixtures/reference-embeddings.json` and `tests/fixtures/tokenizer-reference.json`. No Python parity claim. `composer accuracy` before and after 25/25 at four decimals, max error 4.9e-5, mean 2.0e-5. `composer benchmark` ordinary synthetic layer 5.25 before, 5.61 after. Adjacent R6/R7/R6 5.61/5.62/5.56, no repeatable >2% loss.
* The test walks the actual layer-owned blocks independently, re-derives the offsets from physical lengths and compares every row to source bytes. All 36 tensors, 10616832 F32s, SHA256 `db15c65c649638790db8306aebdc865704ee8a2aaf4c1a16a5038aa88c7feabb`. Also verified scratch one-based, merged, pair and ablation layouts. New tests cover all normal exponents and signs, exceptional halves, irregular widths, first/last terms, block and segment boundaries, 2^53 cancellation, signed zero, query and reduction tails, direct 48-row weights, reuse, empty input and malformed or short reads. No tolerance changes.
* Dense/Gelu/Attention32/PositionPrefix filters: 49679/3134/60/8 assertions per fallback mode. The R5 `check.php` in the preceding reproduction notes matched `900defcc626fec218e9ef3997792702d8b99193c7b2851d180077ea16e34d42e` on fresh R6 and R7, including all four fallback checks on R7. Mixed 4,9,64,4 embeddings matched R6. No dense kernel loaded at model load. With JIT the basic, tall and attention kernels appeared at 4, 9 and 64 tokens respectively. Neither optional kernel loaded on those fallback calls.
* Changed since R6: `src/Model/ModelLoader.php`, `src/Tensor/ProjectionBlocks.php`, `src/Layers/{LinearProjections,Attention,FeedForward}.php`, memory comments in `src/Layers/Encoder.php` and `src/Model/MiniLM.php`, `tools/generate-dense.php` and generated `src/Tensor/{DenseKernel,DenseTallKernel}.php`, `tests/Tensor/{ProjectionBlocksTest,RealWeightsTest}.php`, this log and [raw R7 samples](docs/benchmarks/round7.jsonl). All pre-existing public signatures, lazy paths, arithmetic, model and benchmark inputs preserved. No edits to `Matrix`, the attention consumer or earlier samples.

```text
2dede00453eceea79eada424e78bfb0781b6782325a848152ada78b1b3aa4aef  weights.bin
066bdd58df331b87d0dc94e2894651b10cb749a4019164d6bce67fbb18f02ed8  tools/benchmark-inference.php
42027baf52f57549009c814c5c8b7cd3f43890963d4f2528c5f1fbb039d6d36e  tools/generate-dense.php
477eaf1c34f0ce0ab8755bf67c770133038a82081a05826a139da071c56ce281  DenseKernel.php
32ad922b993cb47823f6319968a70508ed696feb63eb3eb73982377e800c2d4a  DenseTallKernel.php
5e0daf72b8b212ff0c54d17390eb646e0778ecfd568c33d39cf8c61ce40ecf02  DenseAttentionKernel.php, unchanged
0890c7aa7d323f0b6a8c3b5bd0bf8d6ea83900859d3cfebe78b7efb43b51872d  docs/benchmarks/round7.jsonl
```

### Reproduce round 7

Start at the R7 checkout with the same model. Keep `$restore` from above or supply an independently verified R6 tree. `HEAD` is not R6. The following uses fresh copies with independent autoloaders. Compare R6 kernel hashes with the R6 section above. The `suite` function is the unchanged one under “Reproduce round 6”, including its ascending length script.

```bash
set -eu
export XDEBUG_MODE=off
root=$PWD; d=$(mktemp -d)
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
for v in r6 r7; do
    src=$restore; if [ "$v" = r7 ]; then src=$root; fi
    mkdir "$d/$v"; cp -R "$src"/{composer.json,src,tools,tests} "$d/$v/"
    ln -s "$root/models" "$d/$v/models"
    (cd "$d/$v"; composer dump-autoload; cmp tools/benchmark-inference.php "$root/tools/benchmark-inference.php"
     p -r 'require "vendor/autoload.php";foreach([MinilmPhp\Model\ModelLoader::class,MinilmPhp\Layers\Attention::class,MinilmPhp\Layers\LinearProjections::class,MinilmPhp\Tensor\DenseKernel::class,MinilmPhp\Tensor\DenseTallKernel::class] as $c)if(!str_starts_with((new ReflectionClass($c))->getFileName(),getcwd()."/src/"))throw new Exception($c);')
done
(cd "$d/r7"; for i in 1 2; do p tools/generate-dense.php; shasum -a 256 src/Tensor/Dense* > "$d/k$i"; done)
cmp "$d/k1" "$d/k2"; cmp "$d/"{r6,r7}/src/Tensor/DenseAttentionKernel.php
shasum -a 256 "$d/"{r6,r7}/src/Tensor/Dense* tools/benchmark-inference.php models/all-minilm-l6-v2/weights.bin
sleep 3
p -r 'var_dump(PHP_VERSION,getenv("XDEBUG_MODE"),ini_get("opcache.jit_debug"),opcache_get_status(false)["jit"]);'
for v in r6 r7; do (cd "$d/$v"; composer test; composer benchmark; composer accuracy); done
for opt in opcache.enable_cli=0 opcache.jit=off opcache.restrict_api=/nonexistent disable_functions=opcache_get_status; do
    for f in Dense Gelu Attention32 PositionPrefix; do p -d "$opt" tests/run.php "$f"; done
done
# Load only the suite function from R6, not its checkout or run loops.
awk '/^### Reproduce round 6/{r=1} r && /^suite\(\)\{/{s=1} s{print} s && /^}$/{exit}' OPTIMIZATION_LOG.md > "$d/suite.sh"
source "$d/suite.sh"
for label in r6A r7A r7B r6B; do (cd "$d/${label%?}"; suite "$label"); done
for v in r6 r7; do
    (cd "$d/$v"; php -d memory_limit=1G -d opcache.enable_cli=0 -d opcache.jit=disable tools/benchmark-inference.php > "$d/$v-off")
done
echo "$d"
```

R6 schema: `[label,total_ms,load_ms,peak_bytes,batch1_ms,batch2_ms,batch4_ms,sha256]`, with `[N,0,0]` for length runs. Profiles append family timers in ns. Use the output filename as label, replacing `-long` with `-N`. Only `r6A`, `r7A`, `r7B`, `r6B` and their `-cold`, `-64`, `-128`, `-256` samples decide the gates. The 85 labels each contain ten records, including screens, diagnostics and the adjacent checks. Verified all 670 short hashes, 70 each at 64 and 128, 40 at 256. Check them against the R6 samples and recompute the gates:

```bash
php -r '
foreach ([6,7] as $round) foreach(file("docs/benchmarks/round$round.jsonl") as $line){
    $r=json_decode($line,true,512,JSON_THROW_ON_ERROR);
    $n=preg_match("/-(64|128|256)$/",$r[0],$m)?(int)$m[1]:0;
    if($round===6){$hash[$n]=$r[7];continue;}
    if($hash[$n]!==$r[7] || ($n && array_slice($r,4,3)!==[$n,0,0]))throw new Exception($line);
    $t[$r[0]][]=$r[1];$peak[$r[0]]=max($peak[$r[0]]??0,$r[3]);
}
foreach($t as $key=>$a){if(count($a)!==10)throw new Exception($key);sort($a);$med[$key]=($a[4]+$a[5])/2;$p95[$key]=$a[9];}
foreach(["A","B"] as $i){$f="r7$i";$b="r6$i";
    var_dump($i,$med["$f-cold"]<375,max($peak[$f],$peak["$f-cold"])<225000000);
    foreach(["","-64","-128","-256"] as $suffix)var_dump($med[$f.$suffix]<=1.02*$med[$b.$suffix]);
}'
```

## Round 9 Phase 1: single-worker CLI, INCOMPLETE

The candidate passed exactness but missed one speed gate in each comparison. It remains uncommitted and is not an accepted baseline. No replacement runs. Times below are midpoint medians in ms, fresh R7 to CLI. A ran R7 first, B ran CLI first.

| Workload | A | B |
|---|---|---|
| W1, seven starts, report only | 1549.804 to 1583.129 | 1661.580 to 1618.611 |
| W2, one start, report only | 389.803 to 396.767 | 418.529 to 409.233 |
| W3, limit 102% | 31148.259 to 31360.076, 100.6800% PASS | 31575.597 to 32289.758, 102.2618% INCOMPLETE |
| Steady, limit 102% | 156.505 to 162.017, 103.5222% INCOMPLETE | 173.347 to 164.396, 94.8363% PASS |

W1 split in ms, startup / incremental autoload and model load / remainder including JIT, embedding and output. Seven times the empty-process median estimates startup. Subtract that from seven load-only floors for incremental load. Subtract both from W1 for the remainder.

| Runtime | R7 | CLI |
|---|---|---|
| Herd 8.4.28 A | 179.123 / 1023.357 / 347.324 | 179.730 / 1054.577 / 348.821 |
| Herd 8.4.28 B | 183.329 / 1123.723 / 354.527 | 178.933 / 1079.035 / 360.642 |
| Homebrew 8.5.13 diagnostic | 247.068 / 769.698 / 372.319 | 270.438 / 827.721 / 286.396 |

Default Herd W2 without flags: 128M, no active JIT, one warning and memory guidance, exit 2 before model load, no vectors. Scored runs used Herd only. Both configured runtimes reported tracing JIT on, kind 5. Warm OS file cache, serial processes, at least three seconds after PHP writes, one warmup and ten measurements per series. [Reproduction and recovery](docs/benchmarks/round9/README.md), [raw CLI samples](docs/benchmarks/round9/stream.jsonl), [medians, nearest-rank p95 and texts/s](docs/benchmarks/round9/results.txt). The same directory contains four raw `*-steady.jsonl` files, `corpus.txt`, token histogram and SHA256 in `corpus.json`, and `hashes.json`.

Exact vectors and order PASS. All W1 and W2 stdout SHA256 `cabac72fb4bca83bd6121f8ae76d797321f4e991b033668041e3af204766c118`. Decoded batch serialization and all steady samples matched `3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57`. W3 stdout SHA256 `0e3b05785bbfaf5187117bb9818aac0e3dcd3f71fb9d3687c01ced7e8f9da539`. Of 1,000 unique Stage document excerpts, 50 reached 64 tokens or more and 10 reached 256. Separate W3 memory checks at 100 and 1,000 records showed live/peak PHP bytes 220443064/245734224 and 220522600/245899912. The stub checked immediate output and a 256 KiB live growth bound over 100,000 lines.

Before and after: `composer test` 107/57321 to 111/57340 passes/assertions, two optional fixture skips each. `composer benchmark` synthetic layer 5.32 to 5.69 ms. `composer accuracy` 25/25 both, max error 4.9e-5. All four CLI tests passed with CLI OPcache off, JIT off, restricted status and disabled status function. The initial scratch test setup nested the model link under an existing directory. Corrected before baseline testing and timing.

Verified the dirty R7 handoff on `perf/minilm-inference`, HEAD `3b16db0dfd3e9c1bf3f7a05ddb5ead2db3935c80` is R5. Verified 145 backup paths, modes and SHA256s outside the checkout. Independent autoloaders resolved sources inside each copy. Both used the same read-only model copy. All six protocol hashes matched before and after. No inference changes or later phases.

## Round 9 Phase 2: blocked at Phase 1, INCOMPLETE

Recomputed the original report without differences. A steady and B W3 still exceed 102%. Isolated Herd 8.4.28 probes loaded identical inference files and no CLI code in steady. B CLI W3 slowed 7.63% between five-sample halves. Timing variation is plausible, but no scoring defect or justified source correction emerged. All original samples stand. No worker implementation, integration tests or worker scores. All Phase 2 gates remain INCOMPLETE. [Audit, recovery, raw diagnostics and reproduction](docs/benchmarks/round9/phase2-prerequisite/README.md).

### Phase 1 follow-up: identical-code timing controls

Twenty measured R7 processes per workload, plus warmups. First vs last ten and odd vs even median gaps: steady 0.4284% and 0.0634%, W3 0.1803% and 0.1930%. Neither blocked gap exceeded the predeclared 2% diagnostic threshold. All output hashes matched. No demonstrated scheduling defect, no corrected comparison and no change to the original INCOMPLETE verdict. [Control scripts, raw samples and recovery](docs/benchmarks/round9/phase1-variance/README.md).

### Phase 1 follow-up: streaming cost profile

Instrumented R7 and CLI copies, one W3 warmup each then R7/CLI/CLI/R7. Read, parse, JSON and writes totaled 107.090 vs 111.099 ms per 1,000 texts. Between the two CLI runs, wall time changed by 932 ms and embed time by 936 ms. All six hashes matched. No material streaming defect found. These diagnostics do not identify the original slowdown or justify replacement scores. Phase 1 remains INCOMPLETE. [Profiles, path checks and reproduction](docs/benchmarks/round9/phase1-cost/README.md).

## Round 9 Phase 1: prospective interleaved acceptance PASS

Original A/B stay INCOMPLETE. The authorized amendment paired individual observations, C reference first, D CLI first. Steady observations use per-process medians from the unchanged benchmark. One predeclared campaign, no retries. Warm OS cache, serial Herd 8.4.28 tracing JIT. C steady 99.867711%, W3 100.062168%; D steady 100.110079%, W3 99.955958%. All four passed 102%, all hashes matched. No production changes. [Plan, raw data, results, recovery and reproduction](docs/benchmarks/round9/phase1-interleaved/README.md).

## Round 9 Phase 2: opt-in forked workers PASS

The accepted Phase 1 command is the baseline. `--workers N` defaults to one. For N > 1, load once, embed a short and a 64-token text, fork, then reopen only the read handle for lazy lookups to avoid shared seek offsets. The parent dispatches to idle sockets and caps outstanding lines at 16N. The eight-worker scheduling screen favored dynamic dispatch, 7.920 s vs 11.397 s fixed. No fixed scheduler in production.

Warm OS cache, Herd PHP 8.4.28 tracing JIT, serial whole commands. A ran Phase 1 then counts 1–10 per sweep, B reversed. W3 at ten: A 30923.365 → 7351.022 ms (4.2067x), B 30873.688 → 7307.093 ms (4.2252x). PASS ≥3x. Recommend ten on this M4 for bulk and one for small inputs. Exact W1–W3 at every count PASS. Unchanged steady benchmark 100.3520% / 100.0331% PASS. Seven-input SHA256 `3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57`.

JIT stability PASS. All 20 scored ten-worker W3 runs plus two warmups matched with no warnings or crashes. Children compiled additional traces into shared storage. First calls still cost more. Private residency PASS: highest sampled child RPRVT 25 MiB, about 10.3% of even the smallest warmed parent RSS. Five W3 cycles in one group retained the same maximum. Deduplicated group footprint unmeasured, no aggregate memory saving claimed.

Default behavior, fallback, error handling and process cleanup PASS. `composer test` 111/57340 → 113/57367 passes/assertions, two optional skips each. `composer benchmark` synthetic layer 5.73 → 5.72 ms, `composer accuracy` 25/25 both. Six CLI tests and 46 assertions passed in each fallback mode. Killed worker, signals, broken pipe and stalled consumer tests verified child PIDs disappeared. All protected hashes matched. [Full tables, raw samples, test reports, JIT, memory, recovery and reproduction](docs/benchmarks/round9/phase2/README.md).

## Round 9 Phase 3: oversized embedding cache scans PASS

Baseline: verified 516-file Phase 2 working tree, not HEAD. Single texts and fitting batches still use LRU. Oversized batches now read all hits before admitting misses, reuse duplicates from the output and rotate up to half a full cache without promoting scan hits. Unrestricted admissions lost all ten hot texts. Promoting scan hits starved one alternating corpus. Rotation preserved ten hot texts after one scan and split alternating hits evenly after two scans. No inference, similarity or CLI changes.

Herd 8.4.28 tracing JIT, warm OS cache, single model. Every one of ten repeated 2,000-document ranks in each comparison improved from zero document hits and a query miss to 999 document hits plus a query hit. Model calls 2,001 → 1,001. A cold 59.904 → 60.006 s, repeat median 60.177 → 31.040 s (1.939x). B cold 59.879 → 60.601 s, repeat median 60.090 → 31.129 s (1.930x). Steady 100.026% and 99.942%, PASS. Seven-input SHA256 `3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57`. Exact ranking, binary and serialized output PASS. Peak repeat PHP allocation increased 1,324,136 bytes. No retained growth across the last 900 turnover scans.

All 14 gates PASS. Composer tests 113 → 114 passed, two optional skips, accuracy 25/25 both. Synthetic layer 5.44 → 5.67 ms. Four fallback configurations passed cache, task and CLI tests. All protected hashes matched. [Plan, samples, candidate patches, reports, recovery and reproduction commands](docs/benchmarks/round9/phase3/README.md).

## Round 9 Phase 4: exact search, INCOMPLETE

The verified Phase 3 working tree passed baseline Composer checks. Herd 8.4.28 exhausted 1G building the mandatory corpus after 86,000 rows, before search. Each packed 384-float row cost 12,344 bytes. No scored runs or production changes. All 20 gates remain INCOMPLETE pending authorization for a larger synthetic search limit. [Memory evidence, recovery and reproduction](docs/benchmarks/round9/phase4/README.md).

### Phase 4 after memory authorization: PASS

The user authorized 1536M for synthetic search only. All other checks used 1G. The original 1G preflight remains on record. Baseline: verified 637-file Phase 3 working tree, not HEAD. Herd 8.4.28 tracing JIT, warm OS cache, serial interleaved pairs. The same 100,000 seeded 384-dimensional unit vectors and query produced identical serialized results in every primary run.

Top-10 median A 408.339 → 200.086 ms, 2.041×. B 427.581 → 210.607 ms, 2.030×. Full rankings A 403.559 → 319.584 ms, B 416.423 → 325.037 ms. Steady inference +0.41% and −0.88%. Warm diagnostic top-10 screens: norm only 1.107×, heap only 2.017×, buffered sort 1.993×, combined 2.863×. These screens do not replace the fresh-process comparisons.

Search reuses one query norm and keeps a bounded SplMinHeap through K=N/4. Equal scores keep earlier positions. Larger K, null and exceptional NaN scores use stable full sorting. Median extra peak for top 10 fell from 47,070,568 to 146,312 bytes. No claim of equivalent text ranking speedup. Phase 3 hashes and seven-input hash unchanged. Composer tests 114 → 119 passed with two optional skips, accuracy 25/25 both, four fallback suites passed. All 20 gates PASS. Run `python3 docs/benchmarks/round9/phase4/report.py` to verify the [campaign](docs/benchmarks/round9/phase4/README.md). [Commands](docs/benchmarks/round9/phase4/reproduce.md), [measurements and gates](docs/benchmarks/round9/phase4/report.md).

## Round 9 Phase 5: OPcache screens, no production change

Verified 852 paths, hashes and modes against `/private/tmp/minilm5.Ewh7cNzK/snapshot`. Baseline was the accepted working tree, not HEAD `3b16db0dfd3e9c1bf3f7a05ddb5ead2db3935c80`. Independent loaders, original model read-only. Herd 8.4.28, CLI tracing kind 5, 128M JIT, 1G memory. Composer 119 passed, 60,354 assertions, two skips, 25/25 accuracy. Exact seven-input and projection hashes preserved. Baseline load 134.943 ms, steady 159.061 ms.

Source recommendation INCOMPLETE. Tracing wrote no files. A separate JIT-off fill cost 5.58/5.66 s for 49 files, 1,221,016 bytes. Fresh tracing readers loaded those scripts but showed little evidence of hot trace compilation. The main two kernels saved about 5.93 ms in isolated probes. Model load and repeat calls regressed. W1 A 1589.269 → 7335.452 ms, B 1616.672 → 7437.563 ms, against a 20.786 ms control threshold. Steady campaign timed out during A. No README recommendation.

Block screen PASS. The first 21 groups of layer zero intermediate yielded 48 × 8064 exact doubles. Cached require through Matrix took 2.835/2.826 ms against R7 5.038/4.999 ms with checks enabled. Homebrew 8.5.13 diagnostic 1.861 vs 3.344 ms. Full cache INCOMPLETE. Only 44 of 60 generated parts stayed cached. Sources, manifest and binaries added 527,297,914 bytes, setup 12.51 s. Hash validation alone cost about 1.07 s per process. Peak RSS reached 237,453,312 bytes in the partial fallback probe. No complete-cache W1 score or integration. Existing loader, inference, CLI, workers, cache and search remain unchanged.

Round 9 ends here. Run `python3 docs/benchmarks/round9/phase5/scripts/report.py`. [Raw evidence](docs/benchmarks/round9/phase5/README.md), [individual gates and limitations](docs/benchmarks/round9/phase5/report.md), [reproduction](docs/benchmarks/round9/phase5/reproduce.md).
