# Round 2: target 3× end-to-end MiniLM inference in pure PHP

Continue optimizing this repository. Inspect the code, run experiments, implement improvements, verify correctness and append results to `OPTIMIZATION_LOG.md`. Do not stop at a plan.

## Preserve both comparisons

Read `OPTIMIZATION.md`, `OPTIMIZATION_LOG.md`, `docs/Stage03.md`, the benchmark scripts and the tests first. Check `git status`. Round 1 may still be uncommitted. Save a reproducible snapshot of the working implementation, including untracked generated source, before editing. Do not overwrite user changes or reset the baseline.

- Original revision: `95b7c08eb8c676bae7af9dc18de61f9115ab0d91`. Steady medians: 582.436 and 597.209 ms.
- Round 1: 253.809 and 256.522 ms, or 2.295× and 2.328×. Cold median: 543.648 ms. Peak PHP allocation: 329,642,720 bytes.
- Goal: at least 3.00× steady speedup over the original in two repeated comparisons. The first historical baseline implies a ceiling of 194.145 ms. Report gains against round 1 separately. Never substitute round 1 for the original.

## Measure before changing code

Run `composer test` and `composer benchmark`. Follow the log's commands to reproduce the original and round 1 on the same machine, with identical PHP, tracing JIT, Xdebug settings and model checksum. Verify JIT is active. Wait at least three seconds after writing PHP files before timing.

Keep `tools/benchmark-inference.php` and its seven inputs fixed. Include all recurring work. Use one warmup and at least ten measured complete workloads per steady comparison. Measure ten fresh-process cold runs separately. Repeat the comparisons and retain raw timings. Report median, nearest-rank p95, sentences/s, peak memory, load time, per-batch latency and embedding hashes. Run separate diagnostics for 64, 128 and 256 tokens, and check performance without JIT. Do not mix those results into the primary score.

## Investigate in measured order

1. Profile the complete pipeline again. Matrix multiplication took 86% of round 1 time. Estimate the end-to-end ceiling before each experiment.
2. Test changes that reduce weight and activation loads. Compare dimension-specific kernels and packed layouts against the current 16-column tiles. Stage03 rejected an earlier packed layout. Explain what differs before retrying it. Charge any packing cost to the right phase and measure peak memory.
3. Test batching independent sentences through shared linear projections. Preserve sentence boundaries in attention, positions, masks, pooling and output order. Compare single-sentence and batch performance separately.
4. If profiling warrants it, test fused attention or residual normalization and fewer intermediate allocations. Measure cold-start and memory trade-offs. Do not repeat rejected tile sweeps without a new hypothesis.

Keep the library pure PHP and compatible with its existing runtimes and public API. No new dependencies, extensions, FFI, external engines, quantization, precision reductions or approximations without approval. No cached benchmark answers, skipped work, weakened tests or relaxed tolerances. Edit `tools/generate-dense.php` rather than hand-editing generated code. Verify regeneration is deterministic.

For each experiment, log the hypothesis, code change, measurements against both baselines, accuracy, regressions and keep/revert decision. Revert only your own unsuccessful edits. Add regression tests and rerun the full suite. Verify the original embedding hash and published similarities. Report missing fixtures explicitly.

Finish with a comparison table, changed files, reproduction commands, remaining bottlenecks and failed experiments. Claim 3× only if repeated measurements support it without significant workload or memory regressions. If a genuine blocker remains, mark the target INCOMPLETE and explain the evidence and what would unblock it.
