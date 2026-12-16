# Round 3: reach 3× end-to-end MiniLM inference in pure PHP

Work in the current `minilm-php` working tree. Inspect the implementation, profile it, run experiments, keep verified improvements, add regression tests and append results to `OPTIMIZATION_LOG.md`. Do the work, not just a plan.

## Protect the starting point

Run `git status --short --branch` and `git rev-parse HEAD` first. Read `OPTIMIZATION.md`, `OPTIMIZATION_FOLLOWUP.md`, `OPTIMIZATION_LOG.md`, `docs/Stage03.md`, the benchmark scripts, generator, relevant source and tests.

Round 2 is uncommitted. A clean checkout of HEAD alone will lose both rounds. Before editing, save a reproducible snapshot of the entire working implementation, including untracked `src/Tensor/DenseKernel.php`, both tools, tests, logs and `docs/benchmarks/`. Verify the snapshot against the working tree. Do not modify the user's index, reset, clean or overwrite prior changes. Use isolated scratch copies for experiments. If the handoff files are missing, stop and request the round 2 working tree.

## Keep all three references separate

| Reference | Steady medians A / B | How to recover |
|---|---:|---|
| Original | 582.436 / 597.209 ms | `95b7c08eb8c676bae7af9dc18de61f9115ab0d91` |
| Round 1 | 253.809 / 256.522 ms | `minilm-round1-snapshot` or `docs/benchmarks/round1.patch` plus regeneration |
| Round 2 | 236.160 / 237.264 ms | Your verified starting snapshot |

Round 2 cold medians were 493.766 / 495.330 ms, peak PHP allocation 327,599,176 bytes. Its fresh original comparisons reached 2.588× / 2.574×. The goal is **at least 3.00× over the original in two repeated comparisons**, not over round 2. On the original M4, aim for 194.145 ms or less. Report historical and same-session ratios separately. Never exploit a slower baseline or round a near miss up to 3×.

## Measure before editing

Follow the reproduction commands at the end of `OPTIMIZATION_LOG.md`. Run `composer test`, `composer benchmark` and `composer accuracy`. Reproduce all references on the same machine. Verify the model checksum, PHP version, `XDEBUG_MODE=off` and active tracing JIT via `opcache_get_status(false)['jit']`. Wait at least three seconds after writing PHP before timing. Run benchmarks serially.

Keep `tools/benchmark-inference.php` and all seven inputs byte-for-byte unchanged. Include every recurring cost. Per comparison use one warmup and ten or more measured complete steady workloads, plus ten fresh-process cold runs. Repeat the final paired comparisons twice. Save labeled raw samples in `docs/benchmarks/round3.jsonl` without replacing round 2 data. Report median, nearest-rank p95, sentences/s, peak PHP bytes, load time, batch 1/2/4 latencies and embedding hashes. Separately compare 64, 128 and 256 tokens and interpreter-only performance. Do not include diagnostics in the primary score.

## Investigate in measured order

1. Reprofile the full pipeline. Round 2 spent 204.824 of 236.621 ms in matrix products. Holding the rest constant, the historical goal needs about 162.35 ms of matrix work, or 1.26× faster kernels. Recalculate this budget from your measurements.
2. Inspect actual PHP JIT traces, exits and generated machine code where the installed build exposes them. Compare winning and failing loops. Look for spills, repeated array guards, address calculations and interpreter fallback. Separate observations from hypotheses. If assembly is unavailable, use trace diagnostics and controlled comparisons. Disable debug output for scored runs.
3. Test instruction schedules that shorten live ranges while retaining weight and activation reuse. Compare inner-dimension cache blocking that carries each existing sum forward in exact order. Test activation interleaving, charging all rearrangement to inference. Do not repeat tile sweeps, paired reductions or all-weight preloads without a new, testable explanation.
4. If profiling supports it, try combining Q/K/V projections to reuse input loads. Preserve head and sentence boundaries, masks, positions, pooling and output order. For conversion-time packing, keep existing models compatible, verify identical source weights, and report conversion time, disk size, load cost and peak memory separately. Explain how the design differs from Stage03 and round 2 before retrying packing or batching.

For each experiment, record its expected end-to-end ceiling, change, measured result against each reference, accuracy, regressions and keep/revert decision. Microbenchmarks can screen ideas but cannot establish a win. Reprofile after meaningful gains. Revert only your own unsuccessful changes.

## Correctness and completion

Keep pure PHP, PHP 8.2+ compatibility and public signatures. No new dependencies, extensions, FFI, external engines, worker processes, quantization, precision reductions, approximations, cached answers, skipped work, benchmark-specific paths or relaxed tolerances. Preserve bias-first accumulation and reduction order. Edit `tools/generate-dense.php`, never the generated kernel directly. Verify deterministic regeneration twice.

The seven-input serialized embedding SHA256 must remain `3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57`. Verify long-input hashes against the log, all 25 published similarities and the full test suite. Round 2 passed 90 tests with 5,335 assertions. Report whether `tests/fixtures/reference-embeddings.json` and `tests/fixtures/tokenizer-reference.json` are available. Test tile tails, 32-output attention products and the no-JIT fallback.

Finish with a comparison table, changed files, exact reproduction commands, failed experiments and remaining bottlenecks. Claim 3× only with repeated evidence, preserved accuracy and no significant workload or memory regressions. If the target remains blocked, mark it **INCOMPLETE**, quantify the gap and explain what evidence or approval would unblock the next attempt.