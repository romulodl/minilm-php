# Phase 2 prerequisite audit, blocked

No new scores. `php docs/benchmarks/round9/report.php | diff - docs/benchmarks/round9/results.txt` produced no differences. The report validates recorded hashes and ten samples per label. The timer includes process exit and excludes hashing. The driver selects the reference by label suffix. No scoring error found.

`run.sh` measures steady in one process before all other workloads for each tree. The ten samples therefore share a process and are separated from the other tree's samples by several minutes. The original R7 steady median rose 10.76% between A and B, much more than the A miss. The CLI is absent from steady. Both probes loaded the same 28 non-vendor files by relative path and SHA256, including shared weights.php. All twenty serialized hashes matched. The A miss is consistent with run-to-run variation, not time spent streaming.

In the original B-cli-W3 series every one of the last five samples exceeded every one of the first five. Their medians were 33618.264 vs 31234.734 ms, up 7.63%. The following B-r7 steady process dropped from 189.669 to 167.358 ms across its two halves. This suggests a transient slowdown spanning the boundary. No host telemetry identifies its cause. The CLI does extra validation and checked writes, so a smaller real W3 cost cannot be ruled out. Halves are diagnostics only. Neither the variation nor the block schedule invalidates the protocol scores. No justified correction or replacement trials.

## Recovery and reproduction

`status`, `head` and `manifest.json` describe the original checkout. Verified 163 paths, modes and SHA256s in `/tmp/r9check.nkxnbRu1/backup`. Run `bash recover` from this directory to copy to a new directory while the local snapshot exists. All six protocol hashes matched before and after the probes.

The initial R7 path guard rejected the shared model's weights.php after the benchmark finished. Both streams are retained as `initial-probe.*`. The corrected diagnostic allows the shared model directory. `probe-*.paths` contains the runtime, JIT status and loaded files. `probe-*.jsonl` contains unscored benchmark output, not paired comparisons.

```bash
set -eu
export XDEBUG_MODE=off
d=$(mktemp -d)
ln -s /tmp/r9.HI4pns/models "$d/models"
for v in r7 cli; do
  src=/tmp/r9check.nkxnbRu1/backup
  if [ "$v" = r7 ]; then src=/tmp/r9.HI4pns/backup; fi
  mkdir "$d/$v"; cp -R "$src"/{composer.json,src,tools,bin} "$d/$v/"
  (cd "$d/$v"; ln -s ../models models; composer dump-autoload)
done
sleep 3
for v in r7 cli; do
  (cd "$d/$v"; php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M -r '
    fwrite(STDERR,json_encode([PHP_VERSION,realpath("models"),opcache_get_status(false)["jit"]])."\n");
    require "tools/benchmark-inference.php";
    foreach(get_included_files() as $f){
      if(!str_starts_with($f,getcwd()."/")&&!str_starts_with($f,realpath("models")."/"))throw new Exception($f);
      fwrite(STDERR,hash_file("sha256",$f)." ".$f."\n");
    }' > ../probe-$v.jsonl 2> ../probe-$v.paths)
done
```
