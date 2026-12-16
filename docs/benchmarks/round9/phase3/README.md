# Round 9 Phase 3: cache rotation, PASS

The baseline is the uncommitted Phase 2 tree, not HEAD. `status`, `head`, `manifest.json`, `protected` and `protected-after` document the handoff. The external snapshot matched all 516 relative paths, SHA256s and modes from `git ls-files -co --exclude-standard -z`. Run `bash recover` to copy it to a new directory on the original host while the temporary snapshot exists. Earlier artifacts were not regenerated. The initial scratch test (`before-test`) could not find weights because tracked metadata already created a models directory. Moved that directory aside in the disposable trees and linked the shared read-only copy before baseline testing (`verified-before-*`) and all comparisons.

## What changed

`rank` embeds the query first. Previously `embedMany` called `embed` on every occurrence. A hit unsets and reinserts the key at the tail. A miss calls `MiniLM::embed` (tokenize, encode, pool, normalize), then evicts the first key if full. The query competes for the same slots. At capacity two the trace `q a b c q a b c` produced `q, qa, ab, bc, cq, qa, ab, bc` oldest first, all misses. Repeating one, two or three documents yielded 1, 2 or 0 hits. `probe.jsonl` shows the real repeated rank also missed all 2,001 inputs. Duplicates after eviction ran inference again. PHP converts canonical in-range decimal string keys to integers, but `01`, `+1`, `-0`, empty, Unicode and embedded NUL strings remain distinct. See `preflight` and the policy tests. The implementation passes original strings, never converted keys, to the model.

All screens preserve single and fitting LRU, including long lists with few distinct keys. For oversized scans each uses the output itself to reuse duplicates, reads hits before admitting misses and admits only after successful inference. All take expected O(n) time and O(u) temporary indices for n inputs and u distinct texts, in addition to the requested output. No persistent fields added. The three patches and `control`, `all`, `half`, `rotate` JSONL files use the same deterministic model substitute in isolated copies. Each had identical serialized and binary results for 1,137 calls. Hit counts below exclude queries and within-call reuse.

| Policy | W3 repeats | ABABAB | AABBAA | Hot 10 after scan |
|---|---:|---|---|---:|
| Original | 0 | 0 0 0 0 0 0 | 0 0 0 0 0 0 | 0 |
| Admit all misses after hits | 999 | 0 0 0 0 0 0 | 0 1000 0 1000 0 1000 | 0 |
| Limit admissions, promote hits | 999 | 0 0 500 0 500 0 | 0 1000 0 500 0 500 | 10 |
| Limit admissions, no scan promotion | 999 | 0 0 500 500 500 500 | 0 1000 0 500 0 500 | 10 |

Admitting everything replaces stale entries fastest but loses the hot set. Promoting all hits repeatedly evicts B in alternating scans. The chosen policy rotates the oldest slots without promotion during oversized scans. It admits the tail of first-time misses up to max(free slots, ceil(capacity/2)). Every oversized scan has at least one miss, so even at capacity one the cache advances. Without ordinary accesses refreshing an entry it must leave within capacity oversized scans. Two disjoint full rotations replace a full cache. A newly repeated disjoint corpus gets 500 hits on the second scan and 1,000 on the third. One unrelated scan preserved 10/10 recently used texts even when full; three scans left zero. W7 forward/reverse/shuffle/rotation gave 0/1000/1000/1000 vs 0/1000/299/308. The new policy reads all overlaps regardless of order. W6 at capacity two saved two calls on each duplicate-heavy rank, 7 to 5 then 5 to 3. W8 and the independent real audit show no retention or reuse when disabled. W9 covers boundary sizes; W10 ends with a fitting hot set.

## Scored results

[Prospective plan](plan.md), [checksums](predeclared.sha256), [report](results). Apple M4, warm OS cache, Herd 8.4.28, tracing JIT kind 5. One process at a time. Independent A and B copies per version. Steady interleaves individual processes, A baseline first and B candidate first. Each W3 series stays in one process with one model. A separate warmup cache is discarded before the recorded empty-cache scan. Ten subsequent calls share one cache and ranker. Times in seconds, midpoint median / nearest-rank p95. Cold is a single first scan per series, not a median.

| Pair | Cold base → new | Repeat base | Repeat new | Speedup | Docs/s base → new | Steady ratio |
|---|---|---|---|---:|---|---:|
| A | 59.904 → 60.006 | 60.177 / 61.519 | 31.040 / 31.495 | 1.939x | 33.24 → 64.43 | 100.026% |
| B | 59.879 → 60.601 | 60.090 / 60.733 | 31.129 / 31.467 | 1.930x | 33.28 → 64.25 | 99.942% |

Cold increased 0.17% and 1.21%, with no calls avoided. On **each** repeat 1–10 of A and 1–10 of B: baseline documents 0 hits/2000 misses, query 0/1, 2001 model calls. Candidate documents 999/1001 (49.95% hits), query 1/0, 1001 calls. 20,000 calls avoided across the measured repeats. Long documents have unequal costs. The remaining 1,001 inferences dominate wall time. W2 real hits 0/1000/1000 vs 0/0/0.

`{A,B}-{base,new}.jsonl` and diagnostics use named fields. `i` is zero-based within `label`; `n`, `unique` exclude the query. `before`, `after` are occupancy. `qh/qm` are query hits/misses. `hits + miss + reuse = n`; `calls = miss + qm`. Misses count actual model entries; query calls are sampled at batch entry. With unique inputs every other access is a persistent hit. Only scalar counters for calls and evictions plus the boundary sample are in scored copies. Separate `real-*-audit.jsonl` checks actual first-access hit branches independently against inference counts, including top 17. Duplicate diagnostics record first access per text, counting reuse of a query as within-call reuse. `ms` excludes hashing. `sha` hashes serialized output, `binary` hashes concatenated packed embeddings. `order` shows small cache keys. `*.paths` and `*.preflight` record sources and runtime. Steady files retain the unchanged benchmark schema, index 0 warmup process, then ten process medians of ten warmed timings each.

Exact SHA256s, both versions:

```
seven     3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57
vectors A ee3033b2a3e4e6fe52b089b1c057591185366d62903daf87898c9debb1a01b9f
binary A  6fa5728553282108e647927148fd10de8f74e7bcf3582fe552f14efa894dda39
rank A    f88485afa32c127e7314977f3ce9fab8c828f6d77dc4cf173bae65ea22de74bc
rank B    aa965346bf6d643de7886d893ec85eaddb48554837a4e80654942ca9f327e4cc
top 17 A  e437526c925437a1176fe1cc2569e74b777ff055c74bf6c9f08a95c409bd2d9c
```

## Allocation and overhead

PHP live bytes, not reserved or RSS. `live` precedes the call, `peak` resets per call before hashing, `withResult` includes the output and any diagnostic map, `released` follows release of both. Cold W3 candidate 221216864 → 234390800 → 233601976, i.e. 788824 bytes released with ranks and 12385112 retained above warm model. Repeat peak increased from 270153736 to 271477872. Third real W2 released to its starting 233642240 from 246105136 with results and instrumentation. W10 scans 101–1000 had identical post-release live bytes 217940224, max peak 218024608 at capacity 100. Cache hits share PHP arrays by value until mutation. Only `remember` inserts new entries and removes a victim before insertion at capacity. Duplicate positions and miss indices die with the call. No prior results are stored outside the one cache.

Uninstrumented constant-vector diagnostics (`plain` vs `check`, one warmup block then ten blocks of 100 calls) isolate service and dispatch costs without real inference. Median/p95 per hot 100 texts: 6.48/8.60 → 4.85/6.04 microseconds. Repeated 2000: 0.387/0.390 → 0.163/0.164 ms, peak over starting live allocation 37304 → 139432 bytes. These are diagnostics, not a claim of faster small calls. No memory saving claimed.

## Gates

1 and 2 PASS, every W3 repeat in both pairs. 3 and 4 PASS, exact vectors, binary, scores, indices, ties, top K and seven inputs. 5 and 6 PASS, fitting LRU and capacity. 7 and 8 PASS, bounded retained state and turnover. 9 and 10 PASS, alternating, one-off and disabled. 11 PASS, `composer test` 113/57367 → 114/57369 passes/assertions, two optional skips each. `composer accuracy` 25/25 both. `composer benchmark` synthetic layer 5.44 → 5.67 ms, separate from the steady gate. 12 and 13 PASS, no arithmetic changes and both steady ratios below 102%. 14 PASS, CLI and workers, all 13 relevant tests in each fallback configuration. See `verified-before-*`, `candidate-test`, `after-*` and `fallback-*`.

## Reproduction

Start from this checkout, use a fresh output directory. A and B each contain 2,000 distinct Stage excerpts, 100 at least 64 tokens including 20 at 256. The first 1,000 A lines match Phase 1. See `corpus.jsonl` for hashes and token histograms. Query is `How does the encoder work?`. Never instrument the checkout.

```bash
set -eu
export XDEBUG_MODE=off
root=$PWD; o=$root/docs/benchmarks/round9/phase3; d=$(mktemp -d); out=$d/out; mkdir "$out"
s=/tmp/r9cache.jTLpoByI/snapshot
cp -R models "$d/models"; chmod -R a-w "$d/models"
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
for v in probe control all half rotate real-base real-new A-base A-new B-base B-new plain check; do
  mkdir "$d/$v"; cp -Rp "$s"/{src,tools,tests,bin,docs,composer.json} "$d/$v/"
  (cd "$d/$v"; ln -s ../models models; composer dump-autoload
   case $v in all|half) patch src/Tasks/Embeddings.php < "$o/$v.patch";; rotate|*-new|check) cp "$root/src/Tasks/Embeddings.php" src/Tasks/;; esac)
done
cp tests/Tasks/{CachePolicyTest.php,cache-policy.php} "$d/check/tests/Tasks/"
sleep 3
(cd "$d/plain"; composer test; composer benchmark; composer accuracy; p "$o/corpus.php" "$out")
for v in A B; do cmp "$out/$v.txt" "$o/$v.txt"; done
(cd "$d/probe"; python3 "$o/instrument.py"; sleep 3; p "$root/tools/benchmark-cache.php" "$o" probe > "$out/probe.jsonl")
bash "$o/run.sh" "$d" "$out" screen
(cd "$d/rotate"; python3 "$o/instrument.py" policy; sleep 3; p "$root/tools/benchmark-cache.php" "$o" policy > "$out/rotate.jsonl")
bash "$o/run.sh" "$d" "$out" real
bash "$o/run.sh" "$d" "$out" score
cp "$o/report.py" "$out/"; python3 "$out/report.py"
for v in real-base real-new; do (cd "$d/$v"; p "$o/audit.php"); done
for v in plain check; do (cd "$d/$v"; p "$o/overhead.php"); done
cd "$d/check"; composer test; composer benchmark; composer accuracy
for opt in opcache.enable_cli=0 opcache.jit=off opcache.restrict_api=/nonexistent disable_functions=opcache_get_status; do
  p -d "$opt" -r 'var_dump(function_exists("opcache_get_status") ? (@opcache_get_status(false)["jit"]??null):"disabled");'
  for f in CachePolicy TasksTest EmbeddingStream; do p -d "$opt" tests/run.php "$f"; done
done
```
