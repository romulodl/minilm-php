# W3 streaming cost diagnostic

Instrumented full-corpus profiles, not scores. One warmup per path then reference, CLI, CLI, reference. No excluded measurements. Midpoints of the two observations per path, milliseconds per 1,000 texts:

| Path | Wall | Read | Parse and validate | Embed | JSON | Write | Residual |
|---|---:|---:|---:|---:|---:|---:|---:|
| R7 | 30843.889 | 0.632 | 0.274 | 30551.397 | 100.080 | 6.105 | 185.402 |
| CLI | 31370.557 | 0.473 | 2.820 | 31079.636 | 102.080 | 5.726 | 179.823 |

Read, parse, encode and write together cost 107.090 vs 111.099 ms. The 4.008 ms difference is 0.013% of reference wall time. CLI reading, validation and writing together took 9.019 ms, compared with the original B excess of 82.65 ms above the limit. Both paths require JSON encoding. Removing all CLI parsing could save at most 2.820 ms here. Keep UTF-8 checks, exact line-ending handling and checked writes.

Between consecutive CLI runs wall time fell 932.086 ms and time inside the embed callable fell 936.062 ms. The embed interval includes dispatch, tokenization, inference and any descheduling during those calls. It does not distinguish CPU contention from JIT effects or a path-dependent cost. The samples do not prove what caused the original misses. No correction or replacement score.

The diagnostic splits the reference expression into timed statements and uses the real CLI loop with timer boundaries. JSON includes newline concatenation on CLI; R7 emits the newline in echo. Residual includes startup, load, shutdown, loop bookkeeping, timing and profile recording. `profiles/*.json` contains nanosecond totals, PHP version, actual included paths and JIT status. `continued.jsonl` records [index, path, wall, read, parse, embed, JSON, write, residual, stdout SHA256] in ms. All six commands returned 1,000 lines and the expected hash. No child stderr.

The initial driver stopped after verifying warmup zero's output because its source guard rejected Herd's own injected valet loader. `samples.jsonl` is empty because the guard preceded printing. The raw profile survives as `profiles/0-r7.json`; its wall time was not recorded. After allowing Herd's loader directory, execution resumed at index 1 without rerunning index 0. Both trees used their own autoloaders and the same read-only model. All 209 pre-existing files matched the recovery manifest before the log append. Run `bash recover` here to restore into a fresh directory.

## Reproduction

Run from the checkout. The script instruments scratch files only. Use fresh directories. The corrected path guard prints index 0 as well.

```bash
set -eo pipefail
export XDEBUG_MODE=off
o=$PWD/docs/benchmarks/round9/phase1-cost
d=$(mktemp -d)
ln -s /tmp/r9cost.SibKQ7IS/backup "$d/backup"
ln -s /tmp/r9.HI4pns/models "$d/models"
for v in r7 cli; do
  src=$d/backup
  if [ "$v" = r7 ]; then src=/tmp/r9.HI4pns/backup; fi
  mkdir "$d/$v"; cp -R "$src"/{composer.json,src,tools,bin} "$d/$v/"
  (cd "$d/$v"; ln -s ../models models; composer dump-autoload)
done
python3 "$o/profile.py" "$d" "$d/profiles" | tee "$d/samples.jsonl"
```
