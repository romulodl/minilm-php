# Phase 4 exact similarity search, PASS

The 1G preflight below failed. The user then authorized 1536M for synthetic search only. [Results, decisions and all gates](report.md) cover the subsequent campaign. See [plan](plan.md), [raw summary](final-results) and [reproduction](reproduce.md).

## Original memory preflight and recovery

`status` ends with HEAD. `git ls-files -co --exclude-standard -z` enumerated 637 files. Verified the complete set of relative paths, SHA256 and modes against `/tmp/search4.fmasNA/snapshot` before editing. `manifest.json` records SHA256 and octal st_mode. Recover into a new directory only, while the external snapshot exists:

```sh
r=$(mktemp -d)
cp -Rp /tmp/search4.fmasNA/snapshot/. "$r/"
cp -Rp vendor "$r/"
ln -s "$PWD/models/all-minilm-l6-v2/weights.bin" "$r/models/all-minilm-l6-v2/weights.bin"
```

The first isolated copy had a nested model link instead of a link replacing the tracked metadata directory. `before-*` retain these setup failures. Moved the copied metadata aside outside the checkout and linked the original models directory for read-only use. `verified-*` are the corrected baseline Composer runs. Independent vendor copies, source paths and JIT in preflight and memory logs. Protected checks in check and after-check.

```sh
a=$PWD/docs/benchmarks/round9/phase4
cd /tmp/search4.fmasNA/base
export XDEBUG_MODE=off
composer test && composer benchmark && composer accuracy
sleep 3
for n in 50000 100000; do
  php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$a/feasibility.php" "$n"
done
```

Memory rows give stage, count, live, reserved, peak live and peak reserved bytes. Corpus then query hashes cover big-endian doubles in order. Result hashes cover PHP serialization. No scored observations. `capacity` gives live bytes per row for batches of 1,000 including outer list overhead. Append, normalize, map, unpack plus array_values and slice all showed the same capacity step at 257. The growth from 40k to 50k without outer list resizing was 12,344 bytes per vector. Estimated 1,234,400,000 bytes for 100k rows alone. The actual 1G run exhausted memory after 86k. At 50k both searches peaked 23,527,136 live bytes above corpus. Request 1536M for synthetic search only.

`rank` embeds query and documents then calls `search` directly. Both `search` and `Similarity::cosine` call `Vector::cosine`, which computes both norms per document and only calls dot when their product is positive. Only dot checks dimensions. Negative K throws before traversal. Zero K still traverses. `array_values` assigns positional indices, potentially copying a non-list. Stable descending usort preserves ties. Both full and limited searches allocate N hits and cost O(ND + N log N) typical time and O(N) auxiliary space before optional slicing.
