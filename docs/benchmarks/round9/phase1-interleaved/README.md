# Phase 1 interleaved acceptance: PASS

See `plan.md` for the prospective protocol amendment and `predeclared.sha256` for the plan and runner hashes saved before execution. One run, no retries. A/B remain INCOMPLETE. C and D passed with unchanged sources. `raw/samples.jsonl` contains all 264 observations including labeled warmups. `raw/{C,D}-{r7,cli}-*.jsonl` retains all 440 steady measurements. Index zero denotes the warmup process. See `results.txt` for medians, p95, throughput, hashes and W1 split. `bash recover` here restores the 224-file snapshot to a new directory.

Reproduce from the checkout with the original local snapshots:

```bash
set -eu
export XDEBUG_MODE=off
o=$PWD/docs/benchmarks/round9/phase1-interleaved
d=$(mktemp -d)
ln -s /tmp/r9.HI4pns/models "$d/models"
for v in r7 cli; do
  src=/tmp/r9pair.1Kyjwjsb/backup
  if [ "$v" = r7 ]; then src=/tmp/r9.HI4pns/backup; fi
  mkdir "$d/$v"; cp -R "$src"/{composer.json,src,tools,bin,docs,tests} "$d/$v/"
  (cd "$d/$v"; ln -s ../models models; composer dump-autoload)
done
python3 "$o/run.py" "$d" "$d/raw"
# Report the archived campaign
python3 "$o/report.py"
```
