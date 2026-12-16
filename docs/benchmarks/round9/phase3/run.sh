set -eu
export XDEBUG_MODE=off
o=$(cd "$(dirname "$0")" && pwd)
h=$o/../../../../tools/benchmark-cache.php
d=$1
out=$2
p(){ php -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
set -C
if [ "$3" = screen ]; then
  for v in control all half; do (cd "$d/$v"; python3 "$o/instrument.py" policy); done
  sleep 3
  for v in control all half; do (cd "$d/$v"; p "$h" "$o" policy > "$out/$v.jsonl" 2> "$out/$v.paths"); done
elif [ "$3" = real ]; then
  for v in real-base real-new; do (cd "$d/$v"; python3 "$o/instrument.py"); done
  sleep 3
  for v in real-base real-new; do (cd "$d/$v"; p "$h" "$o" real > "$out/$v.jsonl" 2> "$out/$v.paths"); done
else
  for v in A-base A-new B-new B-base; do
    (cd "$d/$v"; shasum -a 256 src/Tasks/*.php src/Model/MiniLM.php tools/benchmark-inference.php > "$out/$v.sha256"; p -r 'require "vendor/autoload.php";var_dump(opcache_get_status(false)["jit"],(new ReflectionClass(MinilmPhp\Model\MiniLM::class))->getFileName());' > "$out/$v.preflight")
  done
  sleep 3
  for pair in 'A-base A-new' 'B-new B-base'; do
    for i in {0..10}; do
      for v in $pair; do (cd "$d/$v"; p tools/benchmark-inference.php > "$out/$v-steady-$i.jsonl"); done
    done
    for v in $pair; do (cd "$d/$v"; python3 "$o/instrument.py" score); done
    sleep 3
    for v in $pair; do (cd "$d/$v"; p "$h" "$o" score > "$out/$v.jsonl" 2> "$out/$v.paths"); done
  done
fi
