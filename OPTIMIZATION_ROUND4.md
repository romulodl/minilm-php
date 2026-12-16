# Round 4: target 4× end-to-end MiniLM inference in pure PHP

Work in the current `minilm-php` working tree. Profile, implement, benchmark, verify and keep reproducible improvements. Add regression tests and append your results to `OPTIMIZATION_LOG.md`. Continue autonomously through the final comparisons. Do not stop at a plan or at 3.5×.

## Protect the handoff

Run `git status --short --branch` and `git rev-parse HEAD` first. Read `OPTIMIZATION.md`, `OPTIMIZATION_FOLLOWUP.md`, `OPTIMIZATION_ROUND3.md`, the **entire** `OPTIMIZATION_LOG.md` through “Reproduce round 3”, `docs/Stage03.md`, the benchmark scripts, generator, relevant source and tests. The log exceeds 50 KB. Continue reading if the tool truncates it.

Round 3 is uncommitted. HEAD alone is the original. Before editing or regenerating anything, save a reproducible snapshot of all tracked and nonignored untracked files. Include `src/Tensor/DenseKernel.php`, `src/Tensor/DenseTallKernel.php`, `tools/generate-dense.php`, `tools/benchmark-inference.php`, all tests, logs and `docs/benchmarks/`. Verify file lists, bytes and executable modes against the working tree. Use a separate Git index or an external archive. Record how to recover R3. Do not touch the user's index, reset, clean, switch branches or overwrite earlier work. Use isolated scratch copies for experiments. If the R3 implementation is missing, stop and request the working tree.

## Define the target before changing code

| Reference | Historical steady medians A / B | Recovery |
|---|---:|---|
| Original | 582.436 / 597.209 ms | `95b7c08eb8c676bae7af9dc18de61f9115ab0d91` |
| R1 | 253.809 / 256.522 ms | `minilm-round1-snapshot` or `round1.patch` plus regeneration |
| R2 | 236.160 / 237.264 ms | `minilm-round2-snapshot` or both patches in order plus regeneration |
| R3 | 178.444 / 180.010 ms | Your verified starting snapshot |

R3 reached 3.401× / 3.383× against fresh originals and 3.264× / 3.318× against historical originals. Cold medians were 450.337 / 449.605 ms, peak PHP allocation 327,599,360 bytes.

The goal is **at least 4.00× over the original in each of two fresh paired comparisons**, not over R3. On the original M4 also require both steady medians to be at most **145.609 ms**. That means cutting about 18–19% from R3. The 3.5× checkpoint is 166.410 ms. Report historical and same-session ratios separately. Never exploit a slower baseline, average away a failing comparison or round a miss up to 4×.

## Measure first

Follow the commands at the end of the R3 log. Run `composer test`, `composer benchmark` and `composer accuracy` before optimization and after integration. Reproduce the references on the same machine. Verify the model and benchmark SHA256 against the log. Record hardware, PHP version, `XDEBUG_MODE=off` and active tracing JIT via `opcache_get_status(false)['jit']`. R3 used Herd PHP 8.4.23 on Apple M4, 1G memory limit and 128M JIT buffer. Wait at least three seconds after PHP writes before timing. Run benchmarks serially with identical settings and debug output disabled.

Keep `tools/benchmark-inference.php` and all seven inputs byte-for-byte unchanged. Include every recurring cost. For each full comparison use one warmup and ten measured complete steady workloads, plus ten fresh-process cold runs. Repeat the final series twice with fresh original, R1, R2, R3 and final code. Save labeled raw measurements in `docs/benchmarks/round4.jsonl` using the R3 schema. Do not replace earlier data.

Report median, nearest-rank p95, sentences/s, peak PHP bytes, load time, batch 1/2/4 latencies and hashes. Check cold time through the first call as well as the total. Separately measure 64, 128 and 256 tokens and interpreter-only inference as in R3. Keep diagnostics out of the primary score.

## Investigate in measured order

1. **Reprofile the whole pipeline.** R3 spent 146.498 of 178.454 ms in matrix products and 18.911 ms in GELU. At fixed non-matrix cost the 4× budget is 113.653 ms for products, about 1.29× faster kernels. Even eliminating GELU would not close the gap. Recalculate from your profile, split projections by direction and tile height, and estimate each experiment's end-to-end ceiling.
2. **Reduce accumulator traffic and array checks.** Compare actual JIT traces, exits, blacklisting and register allocation for R3 and each promising schedule. R3's nine-row loop showed 108 annotated sum stores per 324 ordered additions. These are static IR counts, not hardware counters. Use `opcache.jit_debug=0x4003f001` for register allocation and `0x8003f001` for codegen IR in separate diagnostic runs. Inspect assembly if available. Test whether staggered operand loads, earlier last uses or smaller live groups reduce spills without losing reuse. Removing R3's activation resets caused blacklisting. Four-term unrolling increased reloads. Do not repeat tile sweeps or longer unrolls without a new hypothesis and a control.
3. **Optimize exact GELU.** Profile coefficient access, sign handling and output writes. Test alternate table layouts or loop schedules while preserving grid selection, coefficients, Horner order, saturation and special values. Compare bit-for-bit with R3, including signed zero, grid midpoints, extremes and NaN behavior. Charge table initialization to cold inference.
4. **Test layout and memory trade-offs.** If supported by the profile, compare a weight or activation layout designed for the three-step kernel. Explain how it differs from Stage03 and R2/R3 before retrying packing, interleaving, batching or Q/K/V fusion. R2's packed layouts reached about 248 MB but often lost speed or increased load time. Measure conversion, disk size, load, steady inference and peak memory separately. Keep existing model files compatible and verify identical source weights. A memory saving is valuable but does not count as a latency win.

Use microbenchmarks to reject ideas, never to establish a win. Log the hypothesis, change, measured effect vs original and R3, correctness, regressions and keep/revert decision for each trial. Recheck small gains against nearby unchanged controls. Reprofile after meaningful gains. Remove only your own unsuccessful changes.

## Correctness and completion

Keep pure PHP, PHP 8.2+ support, public signatures and existing model behavior. No new dependencies, extensions, FFI, external engines, workers, quantization, reduced precision, approximations, cached answers, skipped work, benchmark-specific paths or relaxed tolerances. Preserve masks, positions, sentence boundaries, pooling and output order.

Preserve bias-first accumulation and exact reduction order. `s = s + a*b + c*d + e*f` is not equivalent to `s += a*b + c*d + e*f`. Edit `tools/generate-dense.php`, never either generated kernel directly. Regenerate twice and verify byte-identical output. Preserve the no-JIT and older-PHP fallbacks and the cold-start benefit of lazy loading.

The seven-input serialized embedding SHA256 must remain `3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57`. Verify every sample and all three long-input hashes against the log. Check all 25 published similarities and the full suite. R3 passed 92 tests with 5,353 assertions. Report whether `tests/fixtures/reference-embeddings.json` and `tests/fixtures/tokenizer-reference.json` are present. Test cancellation, token and inner tails, 32-output attention, disabled JIT and restricted or unavailable OPcache status. Add exact tests for each new path.

Finish with the comparison table, historical and fresh speedups, time reductions, changed files, exact reproduction commands, failed experiments and remaining bottlenecks. Claim 4× only with repeated evidence, preserved accuracy and no significant workload or memory regressions. If blocked, keep verified partial gains, mark the 4× target **INCOMPLETE**, quantify the remaining gap and explain what new evidence or approval would justify another attempt.
