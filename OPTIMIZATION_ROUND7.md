# Round 7: decode projection weights into their final storage

Work autonomously in `minilm-php`. Optimize only how the model reads, decodes, stores and accesses the 36 encoder projection weights. Reduce cold-start latency and retained memory without slowing inference or changing a single output bit. Implement and benchmark competing designs, keep verified gains, add tests and document the evidence. Do not stop at a plan.

## Protect the Round 6 baseline

Run `git status --short --branch` and `git rev-parse HEAD`. At handoff, HEAD `3b16db0dfd3e9c1bf3f7a05ddb5ead2db3935c80` contains R5. **R6 is the working tree**, including untracked `src/Layers/LinearProjections.php` and `src/Tensor/DenseAttentionKernel.php`. Do not use HEAD as the baseline or assume old scratch directories still exist.

Before editing or regenerating anything, snapshot all tracked and nonignored untracked files outside the checkout. Verify relative paths, SHA256s and modes against the working tree, including prompts, log, samples, generator, kernels and tests. Record recovery commands. Use isolated baseline and experiment copies with independent autoloaders and the same read-only model files. Verify which source paths PHP loads. Do not reset, clean, stage, commit, switch branches or overwrite prior work. If you cannot recover and verify R6, stop and report what's missing.

Read the Round 6 section of `OPTIMIZATION_LOG.md` in full, including its reproduction commands. Review earlier weight-layout experiments, `src/Model/ModelLoader.php`, `src/Layers/LinearProjections.php`, the layer factories and constructors, `Matrix`, the generator, benchmarks and relevant tests. Verify the R6 kernel, model and benchmark hashes against the log. Run `composer test`, `composer benchmark` and `composer accuracy` before and after integration.

## Goals on the original Apple M4

| Metric | R6 historical A / B | R7 goal in each comparison |
|---|---:|---:|
| Cold load plus first seven-input workload | 398.562 / 400.019 ms | <375 ms |
| Peak PHP allocation across steady and cold seven-input runs | 242,203,464 bytes | <225,000,000 bytes |
| Steady seven-input workload | 164.143 / 164.481 ms | At most 102% of fresh R6 |
| Steady 64 / 128 / 256 tokens | About 145 / 301 / 661 ms | Each at most 102% of fresh R6 |

Cold and memory are independent goals. Measure model load alone and live PHP bytes immediately after load to establish where gains came from. R6 cold load alone was 170.411 / 170.887 ms, with about 238 MB live. Report all misses as **INCOMPLETE**. Keep a partial improvement only if it reproduces in both comparisons, improves cold or peak beyond measurement noise, does not materially worsen the other, and passes every correctness and inference guard. Reject added complexity for noise-level gains. If no design qualifies, leave R6 implementation intact and publish the negative results.

## Scope

A dedicated internal weight type is explicitly allowed. It may store one-based PHP arrays, logical dimensions and physical offsets independently of `Matrix`. Preserve public signatures, zero-based `Matrix` rows, existing loader methods and ordinary layer constructors. Do not expose one-based arrays as lists or guess a layout from dimensions. Keep the original model format, weights and conversion workflow. No precomputed sidecar, serialized model cache, extra full decoded copy or preloading outside the timer.

Change factories, private ownership and generated weight addressing only as required by the representation. Keep the same projection arithmetic, tile widths, unroll factors, activation panels and dispatch thresholds. Edit `tools/generate-dense.php`, never generated files directly. Regenerate twice and compare bytes. The attention consumer must remain unchanged.

Do not optimize attention, activation lifetime, GELU, embeddings, tokenization, batching, pooling, process reuse or PHP versions. Long inputs and interpreter runs are regression checks only. Do not pursue 4×, 650 ms or other previous goals. No dependencies, extensions, FFI, native helpers, parallelism, approximations, quantization, cached outputs, skipped work, benchmark-specific paths, global GC changes or PHP configuration changes. Keep PHP 8.2+ support, lazy loading and all fallbacks.

## Investigate in this order

1. **Account for the cost.** In diagnostic copies, measure file reads, byte slicing or joining, `unpack()`, merging or reindexing, object construction and release of temporaries. Separate inclusive and exclusive times. Measure live and peak PHP bytes by square, expansion and contraction family, allocator reservation and RSS where available. Sample `gc_status()` at load and batch boundaries. R6 avoided the two early R5 collections. Check that a new representation does not bring them back.

2. **Calculate what each design could save.** R6 decodes rows into 48 streams per tensor. Stream `s` contains logical rows `s, s+48, ...`. The 12- and 16-output tiles share a segment offset. The profile attributed about 134.74 ms to unpacking and 21.66 ms to merging. Eliminating the entire merge cost alone would not close the 23.6 to 25.0 ms cold gap. Measure PHP array capacity steps on this runtime and estimate retained bytes, transient bytes, copies and calls for all 10,616,832 floats before coding. Explain where the additional 17,203,465 bytes of peak savings could come from.

3. **Test direct one-based decoding.** Reproduce the idea behind R6 `testone7399` against fresh R6. Assemble the required bytes in bounded pieces and unpack directly into final storage. Compare against R6's row unpack plus `array_merge`. Include the time and peak cost of assembling noncontiguous bytes. Resolve the starting index outside the multiply loop where possible. Verify that packed arrays remain packed and no consumer silently reindexes or copies them. The earlier screen reported 164.665 ms full load vs 165.786 for `testmerge18997`, with essentially identical peak. That is a control, not evidence of a large win.

4. **Test a materially different ownership strategy.** Use measured capacity boundaries to reduce allocator slack while retaining cheap sequential reads. For example, group complete stream segments into capacity-efficient blocks and resolve block transitions once per output tile. R6 `testsplit19835` reached 230,890,848 bytes but cost 402.065 ms cold. Identify and address that cost before repeating it. Compare at least two distinct designs against R6. Combine changes only after measuring them independently. Do not repeat flat arrays, typed records or suspended decoders without a new reason they could beat their logged results.

5. **Check the whole cost.** Benchmark real square, up and down weights on short and long inputs before full runs. Measure load through the first embedding, full cold workload and later requests. Run repeated mixed lengths on one instance to detect deferred decoding, copies, GC or memory growth. Charge all initialization to cold and recurring decoding to inference. Reprofile the best design and remove each winning component separately to verify its contribution.

For each experiment record the hypothesis, predicted saving, rejection criterion, actual result and decision. If a target remains out of reach, quantify the remaining gap and show which costs block it. Distinguish measured results from estimates. Stop when both goals pass or the experiments establish a specific blocker within this scope.

## Correctness and measurement

- Independently reverse-map the actual retained representation and compare every projection value with the source F32 bytes in logical order. Check all 36 tensors, not just the legacy `projection()` method. R6 concatenated projection SHA256 was `db15c65c649638790db8306aebdc865704ee8a2aaf4c1a16a5038aa88c7feabb`. Preserve little-endian decoding, errors for invalid shapes and truncated data, and bias-first left-to-right accumulation.
- Add exact differential tests against ordinary matrices for first and last elements, segment and block boundaries, nonstandard dimensions, directly constructed 48-row matrices, empty and single-row inputs, tails, cancellation and signed zero. Verify repeated use with JIT on, JIT off, CLI OPcache off and restricted or unavailable OPcache status. Do not relax tests or tolerances. R6 passed 102 tests with 29,490 assertions and two optional skips. Report missing fixtures and verify all 25 published similarities.
- Follow `Reproduce round 6` in the log, replacing original and R5 with the verified R6 snapshot. Use Herd PHP 8.4.23, `XDEBUG_MODE=off`, 1G memory, CLI OPcache and 128M tracing JIT. Verify JIT status, wait at least three seconds after PHP writes and time serially with debug output off. Never score instrumented copies. Leave `tools/benchmark-inference.php` and its inputs byte-identical.
- Run two fresh paired final comparisons, R6 then candidate in A, candidate then R6 in B. Per version and comparison use one warmup and ten steady workloads, ten fresh-process cold workloads, and a separate ascending 64/128/256 run with one warmup and ten calls per length. Run interpreter-only inference separately. Check every serialized embedding hash against R6. Use unrounded midpoint medians for latency, nearest-rank p95 and maximum `memory_get_peak_usage()` across all steady and cold samples for the peak goal. Never reset a scored peak. Report long-input peaks separately.
- Check batches 1/2/4, load through first call, p95 and interpreter performance. Investigate slowdowns above 2% with adjacent R6 controls. Reject repeatable inference regressions above 2%. Do not replace a failed comparison with a favorable rerun.

Append results and reproduction commands to `OPTIMIZATION_LOG.md`. Save labeled raw samples in `docs/benchmarks/round7.jsonl` using the R6 schema. Preserve prior samples. Finish with a pass/fail table for both comparisons, absolute and relative changes, verification results, changed files, rejected designs and any remaining blocker. Keep the final diff limited to weight decoding and ownership, required access changes, tests and evidence.
