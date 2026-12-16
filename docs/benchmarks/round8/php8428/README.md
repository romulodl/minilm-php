# Round 8 rerun on PHP 8.4.28

Same Apple M4, Round 7 source, model, inputs and tracing JIT flags as the [PHP 8.5 comparison](../php85/README.md). Herd now supplies PHP 8.4.28; Homebrew PHP 8.5.13 is the fresh control. Two warm processes per variant, each with one warmup and ten samples. Ten fresh cold processes per variant, reversing variant order on alternate samples.

| Runtime and kernel | Warm A | Warm B | Cold | Load alone, cold |
|---|---:|---:|---:|---:|
| PHP 8.4.28, Round 7 | 158.336 | 159.668 | 349.489 | 133.142 |
| PHP 8.5.13, Round 7 | 158.056 | 161.127 | 304.634 | 88.723 |
| PHP 8.4.28, rolling indices | 157.070 | 157.356 | 347.761 | 133.133 |

Times are medians in ms. Warm latency was effectively tied between runtimes. PHP 8.5 cut cold latency by 12.8%, almost entirely from model loading. The earlier 8.4.23 comparison showed 356.985 ms cold and 136.470 ms load, but those runs were not paired with 8.4.28. Peak PHP allocation was 221,119,528 B on 8.4.28 and 220,993,728 B on 8.5.13 for Round 7.

The separate 8.4.28 profile spent 134.267 ms in projections out of 160.982 ms. The rolling-index experiment saved 0.8–1.4% warm. Both hot loops compiled and showed the same four fewer integer loads and two fewer guards per trace as in the earlier runs, with no change in accumulator stores. Benchmark embeddings and projection screen outputs matched the earlier hashes. No inference changes retained.

PHP 8.4.28 tests: 107 passed, two optional fixture skips, 57,321 assertions.
