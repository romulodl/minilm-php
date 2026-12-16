# Round 6: reduce memory, cold start and long-input latency

Work in the current `minilm-php` tree. Execute this round autonomously through profiling, implementation, benchmarking and verification. Keep reproducible gains, add regression tests and append the evidence to `OPTIMIZATION_LOG.md`. Do not stop at a plan.

R5 reached 3.694× and 3.711× over fresh originals on the seven-input workload. Matrix products still took 143.130 of 165.054 ms. **Change the objective this round.** Make the model cheaper to load and run while protecting short-input speed. Keep 4× as a stretch goal, not a reason to repeat scalar kernel searches.

## Protect the handoff first

Run `git status --short --branch` and `git rev-parse HEAD`. R5 is uncommitted. HEAD `95b7c08eb8c676bae7af9dc18de61f9115ab0d91` is the original implementation. `docs/benchmarks/round4.patch` restores R4 on top of R3, not R5. Do not rely on previous `/tmp` directories.

Before editing or regenerating anything, snapshot all tracked and nonignored untracked files using a separate Git index or external archive. Verify the path list, bytes and executable modes, including both generated kernels, tools, tests, prompts, log and `docs/benchmarks/`. Default `git archive` omits files. Record recovery commands and work in isolated copies. Do not change the user's index or branch, reset, clean or overwrite prior work. If R5 is missing, stop and request the handoff.

Read the previous optimization prompts, the entire `OPTIMIZATION_LOG.md` through the R5 reproduction commands and remaining gap, `docs/Stage03.md`, the benchmarks, generator, relevant source and tests. Continue past file-read truncation. Reproduce the original and verified R5 before optimization. Run `composer test`, `composer benchmark` and `composer accuracy` before and after integration.

## Targets on the original Apple M4

| Metric | R5 reference | Round 6 target |
|---|---:|---:|
| Peak PHP allocation, seven inputs | 327,592,064 bytes | Below 250,000,000 bytes |
| Cold load plus first complete workload | 444.435 / 441.299 ms | Below 400 ms |
| 256-token steady `embed()` | 700.513 ms, repeat 698.963 | Below 650 ms |
| Seven-input steady workload | 162.829 / 164.174 ms | Within 2% of fresh R5 or faster |
| 64 / 128 tokens | 145.209 / 309.530 ms | Within 2% of fresh R5 or faster |

Use unrounded medians for latency and maximum `memory_get_peak_usage()` for memory across **both steady and cold** samples. Apply each target independently in each of two fresh paired comparisons. Report long-input peaks separately. Check batch 1/2/4, load through the first call, p95 and interpreter-only inference for regressions. Investigate any slowdown above 2% with adjacent controls. Do not accept a repeatable short-input regression to meet another target.

## Investigate in measured order

### 1. Weight ownership and memory

Measure allocation by tensor family, decoding temporaries, retained weights, peak during load and live inference buffers. Explain where at least 77.6 MB could be removed before implementing a layout. Distinguish live PHP bytes, allocator-reserved memory and process RSS where available.

R2 reached roughly 248 MB with flat layouts but lost speed or load time. R4 grouped weights reached 262.6 MB and avoided early collections. R5 typed records reached 220.4 MB but more than doubled load time. Treat those results as controls, not solutions. Test a substantially different ownership or decoding strategy that avoids keeping two full representations. Preserve the public `Matrix` and `ModelLoader` contracts. Measure all three projection directions with real weights, short and long inputs, and the full pipeline. If changing storage, verify every decoded weight against the original F32 bytes and report conversion time, disk size, load and peak separately.

### 2. Cold start and garbage collection

Profile file reads, unpacking, reindexing, object construction, autoloading, JIT compilation and first-use initialization. Sample `gc_status()` at load and batch boundaries in diagnostic copies. R4 observed roughly 53 ms in two early collections. Confirm whether this happens in R5 and identify what triggers it. Do not assume those milliseconds are recoverable or additive with memory savings.

Test whether changing allocation lifetimes or ownership reduces collection work without modifying process-wide GC settings. Measure load alone, load through the first embedding, full cold workload and later calls. Run a longer sequence of varied requests to catch deferred collections, retained buffers or memory growth. Reject changes that only move work past the timer.

### 3. Long-sequence attention

Reprofile 64, 128 and 256 tokens. Include `projectScores32`, `scores32`, head extraction, scaling, masked softmax, P·V, concatenation and the large linear projections. Some products bypass `matmulTransposed`. Avoid double-counting nested timers.

At 256 tokens R5 measured 72.648 ms in scoring and 63.354 ms in softmax. Saving 50.5 ms from softmax alone would require eliminating about 80% of its cost. Find a credible combined saving. Test whether adjacent stages can avoid materializing or rereading full score, probability or head matrices. Preserve max subtraction, exponentials, left-to-right denominator accumulation, reciprocal multiplication and the complete mask across key tails. Do not substitute online softmax or reassociate reductions. Test every proposed shortcut against R5 before timing it.

### 4. Challenge the remaining limit

If PHP 8.5 is already installed, compare unchanged R5 and the candidate on it as a separate diagnostic. Verify JIT status and output hashes. Do not install or switch the system runtime. If unavailable, report that and continue. For promising JIT changes inspect separate `opcache.jit_debug=0x4003f001` and `0x8003f001` runs, exits and blacklisting. Static IR counts are not hardware counters.

Do not repeat tile sweeps, unroll searches, operand reordering, reset placement, packing, batching, Q/K/V fusion or R5's suspended decoders without new evidence that addresses their measured failure. Only reopen the 4× pursuit if a new mechanism demonstrates a credible saving of about 19 ms on the actual seven-input workload.

## Nonnegotiable constraints

Keep pure PHP, PHP 8.2+ support, existing public signatures, model compatibility, lazy loading and older-PHP and no-JIT fallbacks. No new dependencies, native extensions, FFI, external engines, parallel workers, lower precision, quantization, approximations, cached answers, skipped computation or benchmark-specific paths. No changes to the user's PHP configuration. Native acceleration requires separate explicit approval.

Preserve bias-first, left-to-right accumulation. Never sum a group of products before adding the running sum. Preserve tokenizer behavior, positions, masks, sentence boundaries, pooling and output order. Edit `tools/generate-dense.php`, never generated kernels directly. Regenerate twice and compare bytes. Never relax tests or tolerances.

## Measurement and completion

Follow the R5 reproduction commands. Use Herd PHP 8.4.23, `XDEBUG_MODE=off`, 1G memory, CLI OPcache and 128M tracing JIT. Verify `opcache_get_status(false)['jit']`, wait at least three seconds after PHP writes and time serially with debug output off. Keep `tools/benchmark-inference.php` and all seven inputs byte-identical. Verify these SHA256 values:

```
2dede00453eceea79eada424e78bfb0781b6782325a848152ada78b1b3aa4aef  models/all-minilm-l6-v2/weights.bin
066bdd58df331b87d0dc94e2894651b10cb749a4019164d6bce67fbb18f02ed8  tools/benchmark-inference.php
7db2717f2ead3a0d109632f0a8843f9384370d70ad7bccd9e9cb006df092f47a  R5 DenseKernel.php
b8700394ef6cb533082fed4983968da56f77c2f0fc1c4ac6abfd3c03cf6b8a22  R5 DenseTallKernel.php
```

For each design, record the hypothesis, expected saving, measurement that would disprove it, result and keep/reject decision. Use microbenchmarks only for screening. Reprofile after meaningful gains and remove each winning component in isolation to verify its contribution.

Run two fresh final series comparing original, verified R5 and candidate. Each version gets one warmup, ten complete steady workloads, ten fresh-process cold workloads and separate length runs with one warmup and ten calls per length in ascending order. Measure interpreter-only inference separately. Save labeled raw samples in `docs/benchmarks/round6.jsonl` using the R5 schema. Report median, nearest-rank p95, sentences/s, peak PHP bytes, load, load through first call, batch times and hashes. Charge recurring work to inference and initialization to cold runs.

Every seven-input serialized embedding SHA256 must equal `3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57`. Check every length hash against the R5 log. Verify all 25 published similarities and the full suite. R5 passed 96 tests with 7,752 assertions. Report missing optional fixtures. Add exact differential tests for new paths, including cancellation, signed zero, irregular dimensions, masked attention, prefix and tail keys, invalid masks, repeated model use, disabled JIT and restricted or unavailable OPcache status.

Finish with a pass/fail table for each target in both comparisons. Report historical and fresh speedups, time reductions, changed files, reproduction commands, rejected designs, remaining bottlenecks and what would justify another attempt. Mark missed goals **INCOMPLETE** and retain only verified improvements. Claim 4× only if both fresh original/candidate ratios are at least 4.00 and both candidate medians are at most 145.609 ms, with exact results and no significant regressions.
