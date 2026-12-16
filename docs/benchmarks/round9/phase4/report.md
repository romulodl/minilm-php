# Search results

Accepted the byte-identical isolated candidate. Only `src/Tasks/Similarity.php` changed in production. No change to `rank`, public `cosine`, `Vector`, cache, CLI, model, or inference code.

## Paired acceptance

Times in ms, median / nearest-rank p95. A ran baseline first in each pair, B reversed it. Each column uses ten fresh-process observations after the warmup pair. See [plan](plan.md) and [final-results](final-results) for unrounded decisions, throughput and memory. No discarded outliers. Fresh processes include first-use effects within search. Even the slowest top-10 candidate sample in A took 437.63 ms, above the baseline median. The gate concerns medians, not a latency bound.

|Series|Baseline|Candidate|Change in median time|
|---|---:|---:|---:|
|A top 10|408.339 / 535.989|200.086 / 437.635|−51.00%, 2.041×|
|B top 10|427.581 / 742.386|210.607 / 386.000|−50.74%, 2.030×|
|A full|403.559 / 532.508|319.584 / 398.466|−20.81%|
|B full|416.423 / 519.185|325.037 / 374.983|−21.95%|
|A steady inference|163.814 / 188.918|164.478 / 174.157|+0.41%|
|B steady inference|169.867 / 187.452|168.375 / 175.648|−0.88%|

Top 10 reached 499,785 and 474,818 vectors/s. This measures precomputed vectors, not a 2× improvement to text ranking. Model inference still dominates uncached text. The small differences in steady inference cannot be attributed to search.

## Attribution and selection

Separate, unscored screens reuse a process and corpus. One warmup and ten observations, median ms below. Different process lifetimes make these unsuitable substitutes for A/B.

|Code|Top 10|vs original|Full|Query norms|Result rows for 10|
|---|---:|---:|---:|---:|---:|
|Original|355.863|1.000×|355.247|100000|100000|
|Reuse norm|321.353|1.107×|314.559|1|100000|
|Heap only|176.424|2.017×|438.321|100000|10|
|Buffered sort only, labeled queue|178.553|1.993×|436.143|100000|151|
|Combined heap|124.306|2.863×|338.646|1|10|

Combined vs norm only 2.585×, vs heap only 1.419×. The two selection-only variants showed 23% and 23% slower full medians despite retaining the baseline full sort. These unpaired screens show substantial variability, not a causal cost of a heap on null. They are not acceptance comparisons.

The independent `base-profile` replay, medians of passes 1–5, measured 41.34 ms for repeated query norms, 52.61 for document norms and 74.36 for dots. Computing and collecting 100,000 cosine scores took 171.24 ms, building associative hits from scores 9.24, sorting 173.54 and slicing 0.001. These are separate loops, not additive cycle counts. All variants evaluated 100,000 scores, document norms and dots on this corpus. Reusing one query norm avoids 99,999 traversals and calls, not a division. The new loop spells out the two lines of `Vector::cosine` because it has no precomputed-norm parameter. It still calls `Vector::norm` and `Vector::dot` unchanged. The norm-only screen also removed the cosine dispatch and outer `array_values`. No independent speedup claimed for those changes.

* The original stable sort invoked 1,731,863 PHP comparator callbacks. It allocated every hit even for K=0. Stable equal scores preserve input position, not the PHP key.
* SplMinHeap compares packed pairs lexicographically in native code. The root is the lowest score and, within a tie, the latest position because the second field is the negated integer index. Rejecting scores equal to the root keeps earlier rows. Extraction then reversal produces best first without a final PHP comparator. On the primary input: 99,990 cutoff checks, 10 initial inserts, 98 replacements, 99,892 rejects, 108 pair allocations, 10 output rows. A counting subclass replay recorded 659 internal comparisons including drain. Drain took 0.006 ms in that instrumented replay. Production has no userland comparator. Time O(ND + N log K + K log K), space O(K) including reversal. For K=1 selection is linear.
* The other strategy appends qualifying rows to a buffer. At 2K it stably sorts and retains K; the last retained score becomes the cutoff. Older ties survive both sorts. It allocated 151 rows, made 1,053 comparator calls, and needed 10,624 extra warm bytes vs 5,688. Worst case O(ND + N log K + K log K), O(K) space. It sometimes won for tiny K but cost more at larger K. This experimental version targets the finite screen only.
* An additional selection replay used SplPriorityQueue with separate `[-score,index]` max priority and `[score,index]` data. It needs two pairs per admission, no PHP comparator, the same asymptotic bounds and no extraction stability. The isolated primary selection loop took 11.64 ms vs 9.33 for SplMinHeap. Allocating 100,000 empty objects took 3.89 vs 3.26 ms. Production creates one heap per bounded search. These single microprobes do not establish universal rankings.

The 8D sweep isolated selection. At N=1k/10k/50k/100k, heap-only at K=N/4 took 0.305/3.225/29.527/101.189 ms vs original 0.457/5.941/60.225/103.282. At N/2 it lost at 10k and 100k. At N−1 it lost at all four sizes. Buffered sort already lost at N/4 for 10k and 100k. Thus use the heap through one quarter, not a K=10 special case. This is a conservative rule, not a precise crossover. Null, K>=N and other large requests sort all rows. No preallocation based on K. Top 10 at N=10 took 0.00254 vs 0.00263 ms original vs combined, at 100 took 0.0291 vs 0.0156, at 1k 0.417 vs 0.105 and at 10k 5.958 vs 0.905. Single sweep samples are noisy, especially for tiny inputs and first JIT traces. All 247 cases per variant matched on dimensions 0–1024 and N=0–100000.

Ordering matters. Using the primary scores as x in 2D documents `[x,1]` against `[1,0]` gives monotone scores. Candidate top-10 times in ms / replacements on 100k: random 7.74/98, ascending 16.74/99990, descending 6.61/0, equal 6.64/0, alternating ±1 6.63/5. Replay counters use the original x values. Even ascending retains only K pairs at a time, but allocates a pair for every row.

JIT microdiagnostic on 5,000 rows of 384 dimensions, warmed median ms off → tracing: baseline search 52.82 → 10.44, heap 49.03 → 8.21, buffer 49.59 → 8.45, combined 32.00 → 6.08. Baseline document norm 14.90 → 2.53, dot 21.76 → 3.55. Dot reads the corresponding second-array element for every coordinate. Calling through Similarity::cosine vs Vector::cosine took 8.32 vs 8.28 with tracing, 0.641 vs 0.573 at 8D. Loop cost matters more here than dispatch. These measurements do not isolate array access from arithmetic or show a change to JIT compilation as the cause of the scored gain.

## Memory and exactness

[Preflight](README.md) and `authorized-memory` include generation and hashing. 1k/10k/50k/100k live bytes: 12,953,184 / 124,294,944 / 618,841,376 / 1,237,102,048. Reserved: 14,680,064 / 125,829,120 / 622,854,144 / 1,245,724,672. At 100k, generation peaked just 12,128 live bytes above built size. Both original searches peaked at 1,284,172,288 live bytes before hashing. A full result retained 39,713,616 extra live bytes. Serialized output was hashed after measurement. No serialization of the whole synthetic corpus.

Median incremental peak during scored top 10 was 47,070,568 → 146,312 bytes. Warm reuse reduced the latter to 5,688. Scored candidate reserved bytes stayed at 1,245,724,672 during top 10; original rose to 1,292,943,360. Both full rankings still needed 47,070,568 extra live bytes. After 1,001 searches with rotating queries sampled live allocation was unchanged at 1,239,302,504 bytes. The separate non-list test constrains peak and retained memory. Positional iteration avoids the `array_values` copy on non-lists. No state outlives the call. If overflow yields NaN, a bounded search restarts with the stable full sort since NaN comparisons are not a total order. This exceptional path costs O(N) space. K=0 still computes the scores for validation but allocates no rows. Zero, underflow and NaN denominators still suppress dot and its length check. No tolerance, epsilon or unit-vector assumption.

Primary min/p5/median/p95/max norms: 0.9999999999999984 / 0.9999999999999993 / 0.9999999999999999 / 1.0000000000000004 / 1.0000000000000016. Query norm 1. Scores: −0.204203 / −0.083471 / 0.0000742 / 0.083994 / 0.236486. Full precision, first and last hashes in every primary JSONL.

```
corpus   3fae8c7d285ae4ea870827fdd5e72cc8c41011521553b824e1d5bc1688c1e30e
query    83c0c8c60eeaa885f498973cb9519690d426c2d3e4da0e953eae2980125dfd45
top10    bdca6c8cb2eb269135eef216ee18a0046afca4038bcc2ed1b83afce38a9b5ecb
full     4c5adae92186204fc3d130f7cd19b6cbb45adc902a5922bdeb63b13815a02603
seven    3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57
rank A   f88485afa32c127e7314977f3ce9fab8c828f6d77dc4cf173bae65ea22de74bc
rank B   aa965346bf6d643de7886d893ec85eaddb48554837a4e80654942ca9f327e4cc
A top17  e437526c925437a1176fe1cc2569e74b777ff055c74bf6c9f08a95c409bd2d9c
```

## Acceptance

|Gate|Verdict|Evidence|
|---|---|---|
|1 A top 10|PASS|2.041×|
|2 B top 10|PASS|2.030×|
|3 A full|PASS|ratio 0.792|
|4 B full|PASS|ratio 0.781|
|5 exact scores|PASS|serialized hashes and binary64 differential checks|
|6 indices|PASS|non-list, reversed and shuffled inputs|
|7 order|PASS|positive, negative and zero ties including cutoff|
|8 K and validation|PASS|negative, zero, null, late mismatch, PHP_INT_MAX|
|9 vector semantics|PASS|mixed magnitudes, signed zero, empty, nonfinite and extreme values|
|10 seven inputs|PASS|all 440 records|
|11 real ranks|PASS|both full and A top 17, 60 exact search/rank cases|
|12 API and PHP 8.2+|PASS|unchanged signatures and PHP 8.2-compatible syntax and SPL by review, runtime tested on 8.4.28|
|13 retained memory|PASS|1,001 calls, no observed growth|
|14 bounded allocation|PASS|10 hits, 108 admissions, no corpus copy|
|15 tests|PASS|114 → 119 passed, 60,354 assertions, two optional skips, accuracy 25/25 both; four fallback suites passed|
|16 inference arithmetic|PASS|protected hashes unchanged|
|17 steady|PASS|A +0.41%, B −0.88%|
|18 cache|PASS|existing counted 999-hit checks and real fresh/warm/disabled ranks|
|19 CLI and workers|PASS|stream and parallel format/order tests, including 2 and 10 workers|
|20 attribution|PASS|independent screens, counters and profiles above|

Composer synthetic layer time 5.42 → 5.61 ms is a single unrelated diagnostic, not the steady inference gate. No worker or cache campaign repeated.
