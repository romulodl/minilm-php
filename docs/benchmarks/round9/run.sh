#!/bin/bash
set -eu
# Supply absolute paths to isolated trees, and an empty output directory.
r7=$1; cli=$2; out=$3; label=$4
export XDEBUG_MODE=off
php=php
case $label in
    diag-*) php=/opt/homebrew/opt/php@8.5/bin/php ;;
esac
case $label in
    *-r7) cd "$r7" ;;
    *-cli) cd "$cli" ;;
    *) exit 2 ;;
esac
p(){ "$php" -d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M "$@"; }
p -r 'require "vendor/autoload.php"; foreach ([MinilmPhp\Model\MiniLM::class, MinilmPhp\Model\ModelLoader::class, MinilmPhp\Tensor\DenseKernel::class] as $c) { $path=(new ReflectionClass($c))->getFileName(); if(!str_starts_with($path,getcwd()."/src/"))throw new Exception($path); echo $path,"\n"; } var_dump(PHP_VERSION,opcache_get_status(false)["jit"]);'
sleep 3
if [[ $label != diag-* ]]; then
    p tools/benchmark-inference.php > "$out/$label-steady.jsonl"
fi
p "$cli/tools/benchmark-cli.php" "$label" "$out/hashes.json" >> "$out/stream.jsonl"
