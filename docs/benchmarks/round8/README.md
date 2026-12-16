# Round 8 screen: rolling projection indices

No inference changes retained. The candidate replaces the per-iteration activation base multiply and weight offset addition with two advancing indices in the generated three-term panel loop. It keeps the additions in the same order and leaves non-panel loops alone. This tests whether simpler index arithmetic reduces JIT checks or loads enough to approach the 145.609 ms warm goal.

Apple M4, Herd PHP 8.4.23 tracing JIT, seven inputs in batches 1/2/4. Each warm process used one warmup and ten measured workloads. The order was base, cursor, cursor, base. Ten fresh cold processes per variant, alternating which variant ran first. Times are median / maximum in ms.

| Run | Round 7 | Cursor |
|---|---:|---:|
| Warm A | 157.938 / 160.838 | 155.778 / 157.759 |
| Warm B | 159.790 / 162.757 | 156.315 / 161.506 |
| Cold | 352.275 / 363.775 | 350.874 / 359.630 |
| Warm, Homebrew PHP 8.4.16 | 162.450 / 164.494 | 160.803 / 163.325 |

Warm gains of 1.4–2.2% on Herd were too small for the goal. Peak PHP allocation was 221,117,968 vs 221,118,016 bytes. Every seven-input embedding hash matched the original. Profiling Round 7 separately gave 131.260 ms of encoder projections out of 157.514 ms total (83%). Shape medians were 45.133, 43.315 and 42.957 ms for square, up and down. These medians need not sum to the median total.

The real-weight screen covered all three projection shapes at nine and six tokens, with 20 timed calls per shape after one warmup. All result hashes matched. Some shapes were faster and others slower; none showed a repeatable double-digit gain. Separate register allocation IR captures confirmed both hot loops compiled. Whole-trace static counts for nine/six rows: integer loads 428/491 → 424/487, guards 336/341 → 334/339, annotated sum stores unchanged at 108/91, and no annotated multiply reloads in either version. These are IR counts, not executed instruction counts. The index change barely touched the costly part of the loop.

Homebrew PHP 8.5.0 could not start because it links to missing `libnetsnmp.40.dylib`. No PHP 8.5 result and no package changes. `composer test` on the unchanged Round 7 sources: 107 passed, two optional fixture skips, 57,321 assertions.

## Reproduce

Use separate copies of the Round 7 sources with `vendor/` and the same model weights. Apply `cursor.patch` in the candidate and regenerate with `php tools/generate-dense.php`. Apply `profile.patch` instead in a third diagnostic copy. Wait at least three seconds after file writes to allow OPcache to compile them. Copy `projection-screen.php` into the root of both clean benchmark copies before running it.

```sh
export XDEBUG_MODE=off
p() { php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
p tools/benchmark-inference.php
p tools/benchmark-inference.php --cold
p projection-screen.php
p -d opcache.jit_debug=0x4003f001 projection-screen.php >/dev/null 2>trace.ir
```

The JSONL files are raw samples; the profile appends per-shape nanoseconds. The two projection-screen text files contain the middle pair of times for each shape in ms and the output hash per process.
