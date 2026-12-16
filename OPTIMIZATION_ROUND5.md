# Round 5: reach 4× by changing how MiniLM executes projections

Work in the current `minilm-php` tree. Pursue a substantial improvement in exact, pure-PHP inference. **Do not spend this round tuning the existing inner loops.** Profile, design, implement, benchmark and verify autonomously. Keep reproducible gains, add regression tests and append results to `OPTIMIZATION_LOG.md`. Do not stop at a plan.

## Success criteria

Beat the original revision `95b7c08eb8c676bae7af9dc18de61f9115ab0d91` by **at least 4.00× in each of two fresh paired steady comparisons**. On the original Apple M4, both final medians must also be **≤145.609 ms**. Use unrounded times. Never average away a miss or benefit from a slower baseline.

| Reference | Steady A / B, ms |
|---|---:|
| Historical original | 582.436 / 597.209 |
| Fresh original in R4 | 611.041 / 611.276 |
| R4 | 164.197 / 164.947 |

R4 needs to lose 18.588 to 19.338 ms. Its instrumented workload spent 143.299 of 164.024 ms in matrix products. Holding other work fixed leaves 124.884 ms for products, requiring 1.147× faster products. Eliminating all 9.324 ms of GELU would still miss. **Find a credible way to save roughly 19 ms across the real workload before investing in an implementation.**

## Protect the working tree

Run `git status --short --branch` and `git rev-parse HEAD` first. R4 is uncommitted. HEAD alone is the original. `minilm-round3-snapshot` is R3, not R4. Before editing or regenerating anything, snapshot all tracked and nonignored untracked files with a separate Git index or external archive. Verify paths, bytes and executable modes against the working tree. Include both generated kernels, tools, tests, logs and `docs/benchmarks/`. Default `git archive` omits files. Record recovery commands. Do not change the user's index or branch, reset, clean or overwrite earlier work. Experiment in isolated copies. If R4 is missing, stop and request the handoff.

Read the prior optimization prompts, the entire `OPTIMIZATION_LOG.md` through the R4 reproduction and verification commands, `docs/Stage03.md`, the benchmarks, generator, relevant source and tests. Continue past any file-read truncation. Reproduce the original and R4 before optimization. Run `composer test`, `composer benchmark` and `composer accuracy` before and after integration.

## What counts as a new approach

No tile sweeps, unroll-depth searches, operand reordering, reset placement, temporary-variable tricks or minor GELU changes. Do not repeat packing, blocking, batching or Q/K/V fusion under a different name. A new design must change **what data is materialized, how often it is fetched, or what the JIT can prove across the hot computation**. A loop change is acceptable only as part of such a design.

1. **Identify the limiting cost.** Reprofile the whole workload by projection direction, token height and batch. Include `Attention::scores32`, which bypasses `matmulTransposed`. Inspect the PHP 8.4 JIT implementation and the actual register-allocation and codegen IR in separate runs with `opcache.jit_debug=0x4003f001` and `0x8003f001`. Check exits, blacklisting and assembly where available. R4's nine-row trace had 108 annotated sum stores, 262 integer loads and 196 guards per 324 ordered adds. These are static counts, not hardware counters. Test competing explanations such as guard cost, accumulator traffic and memory locality rather than assuming one dominates.
2. **Prototype at least two substantially different designs** unless the first already passes the full gate. For each, describe the data flow, the work it removes, how it differs from prior trials, its expected end-to-end saving and a measurement that would disprove the hypothesis. Choose the strongest ideas supported by the profile. Examples to investigate, not a mandatory checklist:
   * **JIT-visible operand representation.** R4's local activation panel cut integer loads from 394 to 262, but weights still come from general PHP arrays. Investigate whether a different ownership or construction boundary lets the compiler remove repeated weight checks or address loads. Demonstrate the effect in a compiled trace. Repacking the same arrays with another stride is insufficient.
   * **Producer-to-consumer layout.** Design adjacent stages together. For example, have a producer emit the next projection's execution layout directly instead of building ordinary rows and then copying them into panels. Quantify the copy cost first. If removing copies alone cannot close the gap, explain what additional reuse the design enables or choose a stronger candidate.
   * **Different projection execution model.** Explore a generated, bounded computation that changes where partial sums live or how long decoded operands survive across output groups. Compare the number of operand fetches, guards and accumulator transfers per ordered addition against R4, including any new intermediate storage. Reject designs that merely move the same work into helpers.
3. **Try to falsify the winners.** Screen with real weights in all three projection directions and representative short and long inputs. Compare against nearby unchanged R4 controls. Use end-to-end measurements and component removal tests to confirm gains. Reprofile after meaningful improvements. If a design fails, record the reason and move to a different mechanism, not a parameter sweep. Alternative installed PHP versions may inform diagnosis but cannot replace the scored runtime.

## Nonnegotiable constraints

Keep pure PHP, PHP 8.2+ compatibility, public signatures, existing model files, lazy loading and the older-PHP and no-JIT fallbacks. No dependencies, native extensions, FFI, external engines, parallel workers, lower precision, quantization, approximations, cached answers, skipped work or benchmark-specific behavior. Preserve bias-first, left-to-right accumulation. Never sum a group of products before adding the running sum. Preserve masks, positions, sentence boundaries, pooling and output order. Change `tools/generate-dense.php`, never the generated kernels directly. Regenerate twice and compare bytes.

Keep `tools/benchmark-inference.php` and all seven inputs byte-identical. Verify model and benchmark SHA256 against R4. Use the R4 reproduction commands, Herd PHP 8.4.23 on the M4, `XDEBUG_MODE=off`, 1G memory and 128M tracing JIT. Verify active JIT via `opcache_get_status(false)['jit']`. Wait at least three seconds after PHP writes. Time serially with debug output off. Charge every recurring cost to inference, initialization to cold runs, and report conversion time, disk footprint and source-weight equivalence separately for any new representation.

## Completion gate

Repeat the final series twice with fresh original, R1, R2, R3, verified R4 and candidate. Each full comparison uses one warmup, ten complete steady workloads and ten fresh-process cold runs. Save labeled raw samples in `docs/benchmarks/round5.jsonl` using the R4 schema. Report median, nearest-rank p95, sentences/s, peak PHP bytes, load, load through first call, batch 1/2/4 times and hashes. Separately measure 64, 128 and 256 tokens and interpreter-only inference. Check any regression against adjacent controls.

Every seven-input serialized embedding SHA256 must equal `3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57`. Verify every long-input hash against R4, all 25 published similarities and the full suite. R4 passed 95 tests with 7,719 assertions. Report missing optional fixtures. Add exact differential tests against R4 for every new path, including cancellation, tails, masked attention and disabled, restricted or unavailable JIT status. Never relax tolerances.

Finish with the comparison table, historical and fresh speedups, time reductions, changed files, reproduction commands, rejected designs and remaining bottlenecks. Claim 4× only with repeated evidence, exact results and no significant workload or memory regressions. Otherwise mark **4× INCOMPLETE**, retain only verified improvements and quantify the remaining gap. Distinguish limits observed in the tested designs from limits of PHP itself. State what new evidence or explicit approval would justify another attempt.
