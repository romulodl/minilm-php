# Reproduction

From repository root, `python3 docs/benchmarks/round9/phase4/report.py` reads the archived samples. For a new campaign use a fresh directory, never these artifact names in place. The original snapshot is `/tmp/search4.fmasNA/snapshot`. If unavailable, copy the accepted checkout into each new tree and reverse `candidate.patch` with `patch -R -p0 src/Tasks/Similarity.php` in base only, checking the resulting SHA256 against `baseline.sha256`. In that case use base as the source for variants.py's snapshot. Do not use HEAD. Use the model files read-only.

```bash
set -eu
export ROOT=$(mktemp -d) XDEBUG_MODE=off
src=$PWD/docs/benchmarks/round9/phase4
a=$ROOT/docs/phase4
mkdir -p "$a"
cp "$src"/{*.php,*.py,run.sh,plan.md,candidate.patch} "$a/"
ln -s "$PWD/docs/benchmarks/round9/phase3" "$ROOT/docs/phase3"
ln -s /tmp/search4.fmasNA/snapshot "$ROOT/snapshot"
for v in base norm heap queue candidate; do
  mkdir "$ROOT/$v"
  cp -Rp "$ROOT/snapshot/." "$ROOT/$v/"
  cp -Rp vendor "$ROOT/$v/"
  mv "$ROOT/$v/models" "$ROOT/$v-meta"
  ln -s "$PWD/models" "$ROOT/$v/models"
  cp tools/benchmark-search.php "$ROOT/$v/tools/"
done
cp src/Tasks/Similarity.php "$ROOT/candidate/src/Tasks/"
cp tests/Tasks/SearchTest.php "$ROOT/candidate/tests/Tasks/"
python3 "$a/variants.py" "$ROOT"
p(){ php -d memory_limit="$1" -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "${@:2}"; }
sleep 3
(cd "$ROOT/base"; composer test; composer benchmark; composer accuracy; p 1536M "$a/feasibility.php")
bash "$a/run.sh" screen base norm heap queue candidate
bash "$a/run.sh" sweep base norm heap queue candidate
(cd "$ROOT/candidate"; composer test)
bash "$a/run.sh" paired
for side in base candidate; do
  (cd "$ROOT/$side"; p 1G "$a/real.php" >"$a/$side-real.jsonl" 2>"$a/$side-real.paths")
done
bash "$a/run.sh" profile base candidate
python3 "$a/count.py" "$ROOT"
sleep 3
for v in base norm heap queue candidate; do
  (cd "$ROOT/audit-$v"; p 1536M tools/benchmark-search.php profile "$a/count.php" >"$a/$v-audit.jsonl")
  for mode in off tracing; do
    (cd "$ROOT/$v"; p 1536M -d opcache.jit=$mode "$a/loops.php" >"$a/$v-$mode.jsonl")
  done
done
(cd "$ROOT/candidate"
 for flag in opcache.enable_cli=0 opcache.jit=off opcache.restrict_api=/not-allowed disable_functions=opcache_get_status; do
   for test in SearchTest TasksTest CachePolicyTest EmbeddingStreamTest; do p 1G -d "$flag" tests/run.php "$test"; done
 done
 composer test; composer benchmark; composer accuracy)
python3 "$a/report.py"
```

## Records

`A|B-index-side.jsonl` contains runtime and paths before/after, start and built memory, input hashes, top10 and full records and distributions. Time rows use `label` for local iteration, `n,d,k` for workload, `ms` for search only and `sha` for SHA256 of serialized hits. `live,reserved` precede the call, `peak,peakReserved` cover the call, `held` includes hits, `released` follows hashing and unset. All sizes in bytes. The separate `.paths` preflight checks inference runtime and model path; `.steady` uses the unchanged inference schema. No timing includes output hashing. Pair number is in the filename. Index 0 is warmup. `*-screen` uses the same JSONL schema with local iteration 0 as warmup. `*-sweep` is one sample per diagnostic case. `*-profile` includes independent replay ms, allocation counts, comparisons and repeated-call samples. `*-off` and `*-tracing` arrays: dimensions, pass, norm, dot, direct cosine, wrapped cosine, search ms, output hash. Ignore pass 0 for the microdiagnostic medians. `*-count.log` preserves an initial diagnostic that counted generator calls before globals existed and emitted warnings. `*-audit.jsonl` uses the corrected guard in count.py, not a rerun of any scored measurement.

`*-real.jsonl` uses Phase 3 A and B in original file order. One model per tree generates full doubles in process. No transfer or binary truncation. `j` selects `How does the encoder work?`, document zero or `What is cosine similarity?`. `input` hashes serialized document vectors, `sha` hashes search results, `rankSha` hashes ranked text rows. Only `ms` differs across trees. The last eight tuples record capacity, K and ranked hash. The standard CachePolicyTest runs the separate counted stand-in against oversized scans, avoiding another Phase 3 campaign.
