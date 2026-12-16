# Round 9 Phase 1 reproduction

Use the original uncommitted R7 snapshot, not HEAD. Recovery to a new directory on this machine: `restore=$(mktemp -d); cp -Rp /tmp/r9.HI4pns/backup/. "$restore/"`. The sibling `manifest` records path, mode and SHA256 for all 145 files in `list`. Both are temporary local files. On another machine supply the verified R7 tree as `$restore`.

```bash
set -eu
export XDEBUG_MODE=off
root=$PWD; d=$(mktemp -d); out=$d/results; mkdir "$out"
cp -R models "$d/models"; chmod -R a-w "$d/models"
for v in r7 cli; do
  src=$restore; if [ "$v" = cli ]; then src=$root; fi
  mkdir "$d/$v"; cp -R "$src"/{src,tools,tests,bin,docs,composer.json} "$d/$v/"
  (cd "$d/$v"; ln -s ../models models; composer dump-autoload)
done
cd "$d/cli"
bench=docs/benchmarks/round9
php tools/cli-corpus.php
cmp "$bench/corpus.txt" "$root/$bench/corpus.txt"
sleep 3
(cd ../r7; composer test; composer benchmark; composer accuracy)
for label in A-r7 A-cli B-cli B-r7 diag-r7 diag-cli; do
  bash "$bench/run.sh" "$d/r7" "$d/cli" "$out" "$label"
done
cp "$bench/report.php" "$out/"; php "$out/report.php"
composer test; composer benchmark; composer accuracy
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
for opt in opcache.enable_cli=0 opcache.jit=off opcache.restrict_api=/nonexistent disable_functions=opcache_get_status; do
  p -d "$opt" -r 'var_dump(function_exists("opcache_get_status") ? (@opcache_get_status(false)["jit"]??null):"disabled");'
  p -d "$opt" tests/run.php EmbeddingStream
done
for n in 100 1000; do
  head -n "$n" "$bench/corpus.txt" | p -r 'register_shutdown_function(fn()=>fwrite(STDERR,json_encode([memory_get_usage(),memory_get_peak_usage()])."\n")); require "bin/minilm-embed";' | shasum -a 256
done
# Default W2, expected exit 2 on Herd with 128M.
unset XDEBUG_MODE
php -r 'var_dump(ini_get("memory_limit"),opcache_get_status(false)["jit"]??null);'
php bin/minilm-embed <<'EOF'
Hello!
How can I reset my password?
Café near the station
A dog runs.
My parcel has not arrived yet.
The weather is lovely today.
When the last train left the station, the passengers who had missed it walked down to the river to find a bus that could take them home before midnight.
EOF
```

`stream.jsonl` stores `[label,wall_ms,texts,workers,stdout_sha256]`. W1 sums seven process times and hashes concatenated stdout. `hashes.json` maps text counts to expected stdout hashes from R7. `*-steady.jsonl` preserves the inference script's `[ms,load_ms,peak_bytes,batch1_ms,batch2_ms,batch4_ms,serialized_sha256]`. Run `php docs/benchmarks/round9/report.php` for `results.txt`. The W1 split estimates seven startup floors, seven load floors less startup, and the balance including first-use JIT, inference and output. These are differences of medians, not internal timers.
