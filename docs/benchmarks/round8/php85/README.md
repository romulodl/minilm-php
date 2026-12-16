# Round 8 follow-up on PHP 8.5

After reinstalling Homebrew PHP, compared 8.5.13 with Herd 8.4.23 on the same Apple M4 and Round 7 source. Also repeated the [rolling-index experiment](../README.md) on 8.5. Both runtimes reported active tracing JIT. Same inputs, model and CLI flags as the earlier screen. Two warm processes per version and kernel, each with one warmup and ten measurements. Ten fresh cold processes per variant; runtime order reversed every other sample.

| Runtime and kernel | Warm A | Warm B | Cold | Load alone, cold |
|---|---:|---:|---:|---:|
| PHP 8.4.23, Round 7 | 159.437 | 159.557 | 356.985 | 136.470 |
| PHP 8.5.13, Round 7 | 159.819 | 159.178 | 303.603 | 89.022 |
| PHP 8.5.13, rolling indices | 158.184 | 158.105 | 304.051 | 88.898 |

All times are medians in ms. PHP 8.5 reduced cold time by 14.95%; 47.448 ms of the 53.382 ms reduction came from the difference in median model load. Warm inference was unchanged. Peak PHP allocation was 221,117,984 B on 8.4 and 220,993,728 B on 8.5, both Round 7. All seven-input embedding hashes matched the original. The real-weight projection screens also matched each other and the 8.4 screen.

The separate 8.5 profile spent 134.400 ms in projections out of 161.258 ms overall. The six- and nine-row loops compiled and the rolling-index change removed the same four load and two guard nodes per trace as on 8.4, with unchanged accumulator stores. Warm gains were only 0.7–1.0%. No inference code changes retained.

PHP 8.5 test run: 107 passed, two optional fixture skips, 57,321 assertions. The NaN edge cases emitted float-to-int warnings in `src/Tensor/Activation.php` on lines 81 and 134. The seven-input benchmarks did not emit warnings.
