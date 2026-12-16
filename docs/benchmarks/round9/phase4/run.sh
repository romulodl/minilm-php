#!/bin/bash
set -euo pipefail
set -C
export XDEBUG_MODE=off
a=$(cd "$(dirname "$0")" && pwd)
d=${ROOT:-/tmp/search4.fmasNA}
p(){ php -d memory_limit="$1" -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "${@:2}"; }
sleep 3
if [[ $1 = paired ]]; then
  for label in A B; do
    sides='base candidate'
    if [[ $label = B ]]; then sides='candidate base'; fi
    for i in {0..10}; do
      for side in $sides; do
        cd "$d/$side"
        f="$a/$label-$i-$side"
        p 1536M tools/benchmark-search.php score >"$f.jsonl"
        p 1G -r 'require "vendor/autoload.php"; echo json_encode([opcache_get_status(false)["jit"],(new ReflectionClass(MinilmPhp\Model\MiniLM::class))->getFileName(),realpath("models")]);' >"$f.paths"
        p 1G tools/benchmark-inference.php >"$f.steady"
      done
    done
  done
else
  for side in "${@:2}"; do
    cd "$d/$side"
    p 1536M tools/benchmark-search.php "$1" "$a/profile.php" >"$a/$side-$1.jsonl"
  done
fi
