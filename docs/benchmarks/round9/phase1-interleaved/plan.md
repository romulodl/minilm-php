# Phase 1 prospective interleaved campaign

One campaign only. Original A/B remain INCOMPLETE under the block protocol. This user-authorized prospective amendment changes pairing granularity, not the candidate, corpus, thresholds or hash requirements. No claim that the original measurements were invalid.

Run C then D. Within each workload run one warmup pair then ten measured pairs. C always R7 then CLI, D always CLI then R7. Order: startup, load, W1, W2, steady, W3. Each whole-command sample uses the existing harness and frozen reference hashes. W1 still sums seven starts. For steady, the unchanged script runs one process per observation; use the midpoint median of its ten post-warmup samples, retaining all internal samples and hashes. This permits interleaving without modifying the benchmark. Warm OS file cache. No concurrent timing, retries, trimming, replacements or pooling across comparisons.

For each series report midpoint median and nearest-rank p95 of ten observations. Each of C and D independently requires CLI median / R7 median <= 1.02 on W3 AND steady, plus exact outputs throughout. W1, W2 and floors report only. Any failure blocks Phase 2. Only this campaign determines acceptance under the amendment. Earlier accuracy, streaming, fallback and PHP 8.5 diagnostics remain applicable to the unchanged sources.
