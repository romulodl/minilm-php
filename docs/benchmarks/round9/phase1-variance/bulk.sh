#!/bin/bash
# One R7 W3 warmup, then 20 identical R7 W3 samples. Same decision rule
# as control.py, using whole-command times. No retries or exclusions.
set -eu
export XDEBUG_MODE=off
r7=$1; cli=$2; out=$3; src=$4
mkdir "$out"
cd "$r7"
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
p -r 'require "vendor/autoload.php"; $j=opcache_get_status(false)["jit"];var_dump(PHP_VERSION,$j,realpath("models"));if(!$j["on"]||$j["kind"]!==5||PHP_VERSION!=="8.4.28")exit(1);foreach([MinilmPhp\Model\MiniLM::class,MinilmPhp\Model\ModelLoader::class,MinilmPhp\Tensor\DenseKernel::class] as $c){$f=(new ReflectionClass($c))->getFileName();echo $f,PHP_EOL;if(!str_starts_with($f,getcwd()."/src/"))exit(2);}' > "$out/runtime"
mkdir -p "$cli/docs/benchmarks/round9"
cp -n "$src"/corpus.{txt,json} "$cli/docs/benchmarks/round9/"
# Reuse the original harness with only W3 selected. Record sample zero too.
awk '/^foreach \(\$series as /{print "$series = array_intersect_key($series, [\"W3\"=>true]);"} {sub(/\$i <= 10/,"$i <= 20");sub(/if \(\$i\) \{/,"if (true) {");print}' "$cli/tools/benchmark-cli.php" > "$cli/tools/bulk-control.php"
sleep 3
p "$cli/tools/bulk-control.php" null-r7 "$src/hashes.json" > "$out/raw.jsonl" 2> "$out/stderr"
python3 - "$out/raw.jsonl" <<'PY'
import sys,json,statistics
rows=list(map(json.loads,open(sys.argv[1])))
assert len(rows)==21 and all(r[2:]==[1000,1,'0e3b05785bbfaf5187117bb9818aac0e3dcd3f71fb9d3687c01ced7e8f9da539'] for r in rows)
a=[r[1] for r in rows[1:]]
for label,x,y in [('blocked',a[:10],a[10:]),('interleaved',a[::2],a[1::2])]:
    u,v=map(statistics.median,[x,y]);print(label,u,v,100*(max(u,v)/min(u,v)-1))
PY
