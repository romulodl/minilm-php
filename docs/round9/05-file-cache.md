# Phase 5: optional OPcache file-cache screens

Start after [Phase 1](01-stream.md). Use the [shared protocol](protocol.md). This phase does not block any other deliverable.

### 5. Use `opcache.file_cache` for the source code

Each CLI process parses and compiles the PHP source again. Round 6 measured about 6 ms to load and compile the two dense kernels. Measure W1 with and without `-d opcache.file_cache=DIR`. Use a new cache directory for each series. Report the run that fills the cache separately. The file cache keeps opcodes only, so the JIT warm-up stays. If the cache wins in both comparisons beyond noise, recommend it in the README. It needs no code change.

### 6. Experiment: decoded weights through `opcache.file_cache`

OPcache stores a constant array literal as an immutable array. With a file cache, a later process can load that array without `unpack()`. The process must still read about 170 MB and fix up every element, so the gain is uncertain. PHP 8.5 already loads the full model in 89 ms.

This round allows a generated weight cache under these conditions:

- The generated files derive from `weights.bin` and record its SHA256. They never replace it. The converter workflow stays the same.
- The loader uses the files only when the OPcache file cache is active and the files match `weights.bin`. In all other cases, it uses the R7 decoder.
- The arrays keep the exact R7 layout and values. Verify every value against the F32 source bytes. The concatenated projection SHA256 must stay `db15c65c649638790db8306aebdc865704ee8a2aaf4c1a16a5038aa88c7feabb`.

Screen the idea before you build it. Generate one PHP file for the largest R7 block (387,072 floats) with `var_export()`. Fill the file cache. Then time `require` of that file in new processes against the R7 decoder on the same block. Use the default consistency checks for the score, and report the effect of turning them off as a diagnostic. Stop and log the result unless `require` is at least 30% faster on PHP 8.4.28. Report the PHP 8.5.13 result too.

If the screen passes, measure the full design:

- the time of the run that fills the cache, and the disk size of the generated files and of the cache
- W1 with and without the cache. Keep the design only if W1 improves by at least 10% in both comparisons.
- steady inference within 2% of R7. Confirm that the hot traces still compile.
- process resident memory. PHP peak bytes may not count arrays in OPcache memory. Do not claim a memory gain from PHP peak bytes alone.

Charge cache discovery, matching and validation to the W1 timer, including any per-invocation hashing. If a source cache recommendation passes, document a private, writable cache directory. For a retained weight cache, add tests for stale files, changed source weights, fallback and exact values. Do not build a full cache if the block screen fails.
