# Aggressive performance optimization for minilm-php

Act as a performance engineer specializing in PHP internals, CPU architecture, tensor operations, and machine learning inference. Inspect the repository, measure the baseline, modify the implementation, and verify the results. Do not stop at a plan.

## Mandatory target

Reduce representative end-to-end inference time by **more than 50%** relative to the original baseline. Speedup must exceed **2.00x**. Exactly 2x does not pass. Pursue 3x to 5x where profiling shows further opportunities. Reduce peak memory and improve readability where possible.

## Establish the baseline before editing code

- Read the documentation, existing tests, benchmark scripts, and earlier optimization decisions. Check `OPTIMIZATION_LOG.md` for prior work. Preserve user changes.
- Run `composer test` and `composer benchmark`. Add a reproducible end-to-end benchmark if needed. Microbenchmarks alone cannot establish success.
- Before optimizing, fix a representative workload with varied input lengths and batch sizes. Use median elapsed time for the complete workload as the primary metric. Measure cold start and steady-state inference separately. Include all recurring work in the timed region.
- Record the original revision, any local changes, hardware, PHP version, JIT settings, model weights, inputs, commands, and results in `OPTIMIZATION_LOG.md`. Preserve a reproducible copy of the original implementation. Never reset the baseline, even across sessions.
- Use identical conditions for each comparison. Warm up steady-state runs and collect at least 10 measured runs per benchmark. Record median and p95 latency, sentences per second, peak memory, and accuracy. Repeat comparisons to rule out noise.

## Optimize iteratively

1. Profile the full pipeline. Rank bottlenecks by time spent and estimate potential end-to-end gains using Amdahl's law.
2. Choose a measurable hypothesis and implement it. Benchmark alternative designs rather than assuming one is faster.
3. Run tests and compare numerical results against the original. Benchmark against both the original and previous implementation.
4. Keep verified improvements. Revert only your own unsuccessful changes. Log each experiment, its measured effect, and the decision in `OPTIMIZATION_LOG.md`.
5. Profile again. Continue autonomously while the target remains unmet. If incremental changes stall, revisit algorithms, data layout, and architecture. Avoid repeating failed experiments.

Investigate candidates in order of measured impact:

- Eliminate redundant computation, precompute invariants, specialize common tensor dimensions, and simplify the inference pipeline.
- Benchmark matrix blocking, weight prepacking, transposition, loop ordering, unrolling, independent accumulators, and specialized vector kernels.
- Explore fused bias and activation operations, attention, softmax, normalization, and fewer intermediate tensors.
- Compare PHP packed arrays, local variables, JIT-friendly loops, built-ins, and reduced dynamic conversions or method calls in hot paths.
- Reuse buffers, avoid copy-on-write overhead, improve locality, and use in-place operations where safe. Account for initialization costs and memory trade-offs.

## Preserve correctness and code quality

Keep the public API, supported runtimes, model compatibility, tokenizer behavior, and pure-PHP implementation. Obtain approval before introducing dependencies, native extensions, FFI, or external inference engines.

Preserve existing numerical tolerances, embedding quality, cosine similarity, and deterministic behavior where applicable. Test edge cases and real inputs. Do not lower precision, quantize weights, or approximate functions without approval.

Follow project conventions. Add regression tests, document non-obvious optimizations, and justify added complexity with measurements. Prefer simpler code when performance is equivalent. Avoid unrelated refactoring.

Never weaken tests, remove validation, shrink workloads, skip computation, cache benchmark-specific answers, move recurring costs outside the timer, cherry-pick results, or hide regressions.

## Completion gate

Calculate `speedup = original_time / optimized_time` and `time_reduction_percent = 100 * (1 - optimized_time / original_time)`.

Declare success only when all conditions hold:

- [ ] End-to-end speedup exceeds 2.00x and elapsed time falls by more than 50% in repeated comparisons. For a 1000 ms baseline, 500 ms fails and 450 ms passes.
- [ ] All tests pass and numerical accuracy is preserved.
- [ ] No significant workload-specific or unacceptable memory regressions remain.
- [ ] Public API compatibility and maintainability are preserved.
- [ ] Changes and results are documented and reproducible.

Do not stop merely because several attempts failed or results are close. If a genuine blocker prevents further work or profiling shows the target is unattainable under current constraints, mark the task **INCOMPLETE**. Report evidence, exhausted approaches, and the specific decision or resource needed to proceed. Never invent results or repeat unproductive experiments indefinitely.

## Final report

Show original, optimized, and percentage change for end-to-end median and p95 latency, throughput, peak memory, model loading, tokenization, matrix multiplication, attention, feed-forward operations, normalization, and accuracy. Identify any unmeasured metrics explicitly.

Include total speedup, time reduction, test results, changed files, each optimization's measured contribution, failed experiments, remaining bottlenecks, exact reproduction commands, and opportunities for 3x to 5x speedup.
