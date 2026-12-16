# Phase 1 timing controls, not acceptance runs

Each script declared its rule before execution. Run R7 against itself, once per workload. Discard only the designated warmup from analysis, retain it on disk. Group the next 20 observations in two ways: first ten vs last ten, then odd vs even. Calculate 100 × (larger midpoint median / smaller midpoint median minus 1). A blocked gap above 2% with an interleaved gap at most 2% would support investigating a scheduling correction. These are two views of the same observations, not independent trials.

| Workload | Blocks, ms | Gap | Interleaved, ms | Gap |
|---|---:|---:|---:|---:|
| Steady process medians | 163.478 / 164.178 | 0.4284% | 163.797 / 163.901 | 0.0634% |
| W3 whole command | 31341.857 / 31398.366 | 0.1803% | 31406.481 / 31345.977 | 0.1930% |

No blocked gap exceeded 2%. Interleaving slightly increased the W3 gap. The original abrupt slowdown did not recur in this control. Neither result establishes systematic timing bias. This test does not measure the CLI's incremental cost or rule out transient interference during the original runs. In particular, the steady processes here were consecutive, not separated by a full W3 series as in the original schedule. No correction or new score is justified by these controls.

Herd PHP 8.4.28, tracing JIT on, shared read-only model, isolated R7 autoloader, serial timing. See `steady/runtime` and `bulk/runtime`. The 21 steady processes each ran the unmodified benchmark, one internal warmup then ten samples. `steady/00.jsonl` is the warmup process. `summary.txt` gives index, Unix start time and process median in ms, then the comparisons. All 210 measured vectors-of-batches hashes matched. `bulk/raw.jsonl` follows the original CLI schema, warmup first. All 21 W3 hashes matched. Neither stderr file contains warnings.

## Reproduction

`bash recover` restores the pre-control snapshot to a new directory. All 174 original paths, modes and hashes matched the manifest before and after the controls. For new isolated copies, run from the project root with the original local R7 and model snapshots available:

```bash
set -eo pipefail
export XDEBUG_MODE=off
src=$PWD/docs/benchmarks/round9; o=$src/phase1-variance; d=$(mktemp -d)
ln -s /tmp/r9.HI4pns/models "$d/models"
for v in r7 cli; do
  tree=/tmp/r9variance.e2UbjadU/backup
  if [ "$v" = r7 ]; then tree=/tmp/r9.HI4pns/backup; fi
  mkdir "$d/$v"; cp -R "$tree"/{composer.json,src,tools,bin} "$d/$v/"
  (cd "$d/$v"; ln -s ../models models; composer dump-autoload)
done
python3 "$o/control.py" "$d/r7" "$d/steady" | tee "$d/summary.txt"
bash "$o/bulk.sh" "$d/r7" "$d/cli" "$d/bulk" "$src" | tee "$d/bulk-summary.txt"
```
