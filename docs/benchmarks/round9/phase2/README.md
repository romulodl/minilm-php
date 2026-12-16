# Round 9 Phase 2: forked workers

Baseline: the [accepted Phase 1 CLI](../phase1-interleaved/README.md), not HEAD. Original Phase 1 A/B still failed under the block schedule. Phase 2 A/B below are new labels in a separate directory. No source changes to inference, decoding or the steady benchmark.

## Whole-command results

Apple M4, ten cores, Herd PHP 8.4.28, warm OS cache, tracing JIT kind 5, Xdebug off, 1G and 128M JIT. Serial `proc_open` timings include startup through exit and reaping. Only the children of the timed command run concurrently. One warmup and ten observations per series. In every A sweep the unmodified command ran first then the candidate at 1 through 10. B reversed that order. One fresh Phase 1 control per sweep. Speedup divides each control median by the corresponding worker median. Efficiency divides speedup by N. Midpoint median / nearest-rank p95 in milliseconds. The W3 input is the frozen 1,000 unique lines with 50 at least 64 tokens, including ten truncated at 256.

| N | A median / p95 | A texts/s | A speedup / efficiency | B median / p95 | B texts/s | B speedup / efficiency |
|---:|---:|---:|---:|---:|---:|---:|
| Phase 1 | 30923 / 31960 | 32.34 | 1 | 30874 / 31106 | 32.39 | 1 |
| 1 | 30913 / 32141 | 32.35 | 1.000 / 100.0% | 30811 / 30919 | 32.46 | 1.002 / 100.2% |
| 2 | 16272 / 16489 | 61.46 | 1.900 / 95.0% | 16211 / 16248 | 61.69 | 1.905 / 95.2% |
| 3 | 11840 / 12921 | 84.46 | 2.612 / 87.1% | 11961 / 12065 | 83.61 | 2.581 / 86.0% |
| 4 | 10598 / 10756 | 94.35 | 2.918 / 72.9% | 10621 / 10778 | 94.15 | 2.907 / 72.7% |
| 5 | 9976 / 10156 | 100.24 | 3.100 / 62.0% | 10016 / 10072 | 99.84 | 3.082 / 61.6% |
| 6 | 9538 / 9640 | 104.85 | 3.242 / 54.0% | 9477 / 9542 | 105.52 | 3.258 / 54.3% |
| 7 | 8447 / 8936 | 118.38 | 3.661 / 52.3% | 8377 / 8463 | 119.37 | 3.685 / 52.6% |
| 8 | 7930 / 8391 | 126.10 | 3.899 / 48.7% | 7940 / 7976 | 125.95 | 3.888 / 48.6% |
| 9 | 7596 / 7982 | 131.65 | 4.071 / 45.2% | 7553 / 7950 | 132.39 | 4.088 / 45.4% |
| 10 | 7351 / 7910 | 136.04 | 4.207 / 42.1% | 7307 / 7499 | 136.85 | 4.225 / 42.3% |

Ten had the lowest median and p95 in both sweeps, and passed private-memory and stability checks. Recommend ten for bulk on this host. Five was the first count to reach 3x. Stay at one for small requests. W2 took 592/588 ms with ten vs 406/402 ms for Phase 1. Scaling is sublinear. A slow early line can fill the bounded reorder window, and the last few long lines can leave workers idle. No attribution to specific CPU or memory bandwidth limits.

`out/results` gives every workload and floor. `out/scored/samples.jsonl` includes warmups, schema `[label,wall_ms,texts,workers,sha256]`, label count 0 denotes Phase 1. Steady is the median of the ten warmed calls per unchanged benchmark process, with raw calls in adjacent files. A 163.3926 to 163.9678 ms (100.3520%), B 163.1867 to 163.2408 (100.0331%). PASS. The driver rejects stderr, nonzero status, missing/extra lines and hash errors. Exact W1–W3 PASS for all counts, including warmups:

```
W1/W2   cabac72fb4bca83bd6121f8ae76d797321f4e991b033668041e3af204766c118
W3      0e3b05785bbfaf5187117bb9818aac0e3dcd3f71fb9d3687c01ced7e8f9da539
steady  3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57
```

## Scheduling and correctness

At eight workers, alternating order, one warmup each and ten measured commands each. Fixed round-robin assigned line i to (i−1) mod 8 with bounded per-worker queues. Dynamic dispatch used the first idle socket. Both capped outstanding records at 128. Median/p95: fixed 11396.792/11533.360 ms, dynamic 7920.302/8101.873 ms. Both matched W3, both sampled up to 25 MiB private per child. Fixed used less private memory on some children that avoided long jobs. Dynamic needed no per-worker input queues and won on throughput. See `out/schedule` and `fixed.patch`. Scheduling screens preceded standard stream mode restoration and zero-byte nonblocking retry handling in the scored version.

One raw line per request, length-prefixed encoded result per reply. Parent multiplexes stdin, stdout and all sockets with partial I/O. One active job per worker, at most 16N assigned but not fully emitted. Each child reopens only weights.bin because inherited descriptors share a seek position and lazy row reads use seek then read. No new weight decoding path. An error frame orders invalid records behind earlier output. A lost worker socket aborts immediately. Parent closes sockets and reaps all children, killing outstanding workers on failure. `process.py` exercises a killed busy worker, SIGINT, SIGTERM, a broken output pipe and stalled stdout with a live input producer. The two runs are `out/process.log` and `out/integrated-process.log`. Both checked previously observed PIDs disappeared. No process leak observed.

## Resident memory

Separate diagnostic runs. `out/memory/N/loaded` and `warm` give parent `ps` RSS in KiB before and after warm-up, before fork. At a drained W3 boundary with stdin held open, `top -l 1 -r` walked memory regions. RPRVT is private resident memory, not MEM, PHP allocation or total RSS. Values are rounded by top. The COW column counts faults, not shared bytes. Child values below follow the raw `.top` order, excluding the parent. The single process at N=1 has no warmed parent and is not subject to the child cap.

| N | Parent KiB loaded / warm | RPRVT MiB after 1,000 texts |
|---:|---:|---|
| 1 | no fork | 247 single process |
| 2 | 237392 / 249968 | 25, 25 |
| 3 | 237040 / 249664 | 21, 21, 25 |
| 4 | 237280 / 249856 | 14, 25, 25, 25 |
| 5 | 237280 / 249856 | 24, 25, 23, 23, 20 |
| 6 | 237296 / 249872 | 23, 25, 13, 14, 12, 20 |
| 7 | 237408 / 250208 | 23, 20, 12, 25, 23, 14, 25 |
| 8 | 237744 / 250336 | 13, 11, 22, 13, 25, 15, 13, 24 |
| 9 | 237184 / 249936 | 23, 23, 25, 24, 13, 25, 14, 21, 20 |
| 10 | 237344 / 250128 | 12, 23, 12, 14, 21, 25, 24, 22, 21, 21 |

Largest displayed child / smallest warmed RSS = 10.3%, PASS against 25%. These are post-inference samples, not instantaneous peaks. At ten workers the same process group ran five consecutive W3 corpora. At 5,000 records children reported 25, 23, 25, 25, 21, 25, 24, 23, 21, 21 MiB. Some grew after longer jobs. No increase in the maximum observed. All five hashes matched.

`vmmap -w` shows the model-bearing PHP heap (tag 250) at matching addresses with `SM=COW` in the parent and children. For example see `10/54545.map` and `10/54550.map`, ranges starting 116200000 and 116400000. The latter process had 106 COW tag 250 regions. Its private resident set is far smaller than the decoded projection data. This supports retained sharing, but does not identify individual physical pages. **Deduplicated group resident footprint: unmeasured for every count.** `footprint -f bytes` reports dirty charges, not unique resident pages. Its group summary after 5,000 texts was 1,673,714,144 bytes. It counts distinct COW shadow objects and cannot establish how many underlying pages remain shared. Do not use that figure or summed RSS as group residency. No aggregate memory saving claimed.

## JIT and fork

`memory.py` records the actual files loaded and JIT state. Before warm-up no dense kernels were loaded. The short call loaded DenseKernel, and the verified 64-token call also loaded DenseTallKernel and DenseAttentionKernel via tile and context dispatch. This verifies paths, not compilation of all traces. In the ten-worker diagnostic used buffer bytes rose from 18,136 to 533,716. Every child inherited 533,716 and all children and parent ended at 758,696. `10/warm.map` and the post-fork maps show tag 251 at 106200000–10e200000 (rw-) and 10e200000–116200000 (r-x), each 128 MiB, PRV before fork, ALI afterward. The executable mapping's residency is not a count of all compiled bytes.

`jit.php` isolates one child at a time. `out/jit.jsonl` job rows are `[pid,tokens,job,embed_ms,used_before,used_after,serialized_hash]`. The parent saw each child's new buffer position after wait, and the next child inherited it. Children can compile more traces into shared storage. First vs median of next five identical calls in ms: 9 tokens 28.84 vs 19.46, 64 tokens 154.52 vs 144.46, 256 tokens 680.51 vs 661.51, fresh child at 9 again 27.14 vs 19.21. Buffer positions 536340 → 558740 → 575296 → 613520 → 613520. First calls are not uniformly warm even without further buffer growth. No per-trace attribution in concurrent runs. Stability PASS: 20 measured plus two warmup full W3 runs at ten with tracing JIT, no warning, crash, exit error or hash mismatch. No PHP 8.5 or other platform stability claim.

## Reproduction and recovery

`status`, `head`, `manifest.json` and `recover` describe the 281-file Phase 2 handoff. Run `bash recover` here to restore to a new directory on the original host. All files matched before integration. `integrated.sha256` identifies the tested sources. All six protected hashes matched. Use a fresh work directory, the accepted Phase 1 snapshot and shared read-only model. From the checkout:

```bash
set -eu
export XDEBUG_MODE=off
o=$PWD/docs/benchmarks/round9/phase2; d=$(mktemp -d); mkdir "$d/out"
ln -s /tmp/r9.HI4pns/models "$d/models"
cp "$o"/{bench.py,memory.py,report.py,jit.php,process.py} "$d/"
for v in one dynamic fixed; do
  src=$PWD; if [ "$v" = one ]; then src=/tmp/r9workers.GJXWp6Ko/backup; fi
  mkdir "$d/$v"; cp -R "$src"/{src,tools,bin,docs,composer.json,tests} "$d/$v/"
  (cd "$d/$v"; ln -s ../models models; composer dump-autoload)
done
patch "$d/fixed/src/Cli/WorkerPool.php" < "$o/fixed.patch"
cd "$d"; sleep 3
(cd one; composer test; composer benchmark; composer accuracy)
python3 bench.py schedule
python3 bench.py scored
python3 report.py
python3 memory.py
cd dynamic
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
p ../jit.php
python3 ../process.py
composer test; composer benchmark; composer accuracy
for opt in opcache.enable_cli=0 opcache.jit=off opcache.restrict_api=/nonexistent disable_functions=opcache_get_status; do
  p -d "$opt" -r 'var_dump(function_exists("opcache_get_status") ? (@opcache_get_status(false)["jit"]??null):"disabled");'
  p -d "$opt" tests/run.php EmbeddingStream
done
```

The macOS diagnostics use `pgrep`, `ps`, `vmmap`, `top` and `footprint`. Python runs external diagnostics, not the installed CLI. `out/before-*`, `after-*`, `fallback-*` and `candidate-test` retain test reports. Composer's root version notice in scratch copies is unrelated to JIT. The two optional Python fixture tests were skipped. `out/*smoke*` is preliminary evidence, not scored.
