# Reproduction

From the original root, verify retained evidence first. Use the original external snapshot for an exact replay. `handoff/recover` copies it to a new directory and does not touch the checkout. If the snapshot has expired, reconstruct the listed files from `handoff/manifest.json`, using the pre-Phase-5 log, and verify modes and hashes before replay. The model and installed vendor directory are external inputs. Never run the generator against a shared directory.

```bash
P=$PWD/docs/benchmarks/round9/phase5
python3 "$P/scripts/report.py" | diff - "$P/results.txt"
shasum -a 256 -c "$P/handoff/protected"
export XDEBUG_MODE=off
umask 077
D=$(mktemp -d /private/tmp/minilm5.XXXXXXXX)
S=/private/tmp/minilm5.Ewh7cNzK/snapshot
for name in base candidate; do
  mkdir "$D/$name"
  rsync -a --exclude=/models/ "$S/" "$D/$name/"
  cp -pR vendor "$D/$name/"
  ln -s "$PWD/models" "$D/$name/models"
done
mkdir "$D/output"
cp -R "$P/scripts" "$D/output/"
R=$D/output/scripts/run.php
F=(-d memory_limit=1G -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=128M)
H="$HOME/Library/Application Support/Herd/bin/php84"
B=/opt/homebrew/opt/php@8.5/bin/php
sleep 3
for name in base candidate; do
  (cd "$D/$name" && "$H" "${F[@]}" -r 'require "vendor/autoload.php";$m=MinilmPhp\Model\MiniLM::load("models/all-minilm-l6-v2");echo (new ReflectionClass($m))->getFileName(),count($m->embed("test"));print_r(opcache_get_status(false)["jit"]);')
done
composer test && composer benchmark && composer accuracy
"$H" "${F[@]}" tools/benchmark-inference.php
"$H" "${F[@]}" "$R" "$D" controls
# Recompute and freeze the control threshold before candidate scoring.
cp "$P/scripts/initial.txt" "$D/output/scripts/initial.php"
sleep 3
"$H" "${F[@]}" "$D/output/scripts/initial.php" "$D" source
# The tracing-only fill did not create files. See amendment.md.
for t in warm steady fallback probe diag; do "$H" "${F[@]}" "$R" "$D" "$t"; done
(cd "$D/base" && echo Hello! | "$H" "${F[@]}" -d opcache.file_cache="$D/warmA" -d opcache.log_verbosity_level=4 bin/minilm-embed)
G=$D/output/scripts/block.php
(cd "$D/candidate" && "$H" "${F[@]}" "$G" "$D" generate)
sleep 3
for v in 84 85; do
  b=$H; if [ "$v" = 85 ]; then b=$B; fi
  mkdir "$D/verify$v"
  (cd "$D/candidate" && "$b" "${F[@]}" "$G" "$D" require)
  "$b" "${F[@]}" -d opcache.jit=off -d opcache.file_cache="$D/verify$v" -r '$x=require $argv[1];echo hash("sha256",serialize($x));' "$D/weights-array.php" > "$D/output/fill$v"
  (cd "$D/candidate" && "$b" "${F[@]}" -d opcache.file_cache="$D/verify$v" -d opcache.log_verbosity_level=4 "$G" "$D" require)
done
for t in block blockOff; do "$H" "${F[@]}" "$R" "$D" "$t"; done
for t in block85 block85Off; do "$B" "${F[@]}" "$R" "$D" "$t"; done
```

Stop unless both default 8.4 block ratios pass and every hash matches. The following is only for reproducing the rejected isolated prototype. Check the pinned manifest digest in the build output before proceeding. Keep sources and cache private, immutable after publication, with no concurrent writers. Never apply the patch in the project checkout.

```bash
C=$P/full-cache
(cd "$D/base" && "$H" "${F[@]}" "$C/build.php" "$D/v1")
(cd "$D/candidate" && patch -p1 < "$C/rejected.patch")
sleep 3
"$H" "${F[@]}" "$C/fill.php" "$D" ef67acf6858694c0f5b88259753fdaa07a15b5d8618164af7af350cf9986de14
(cd "$D/candidate" && P5_ENABLE=1 "$H" "${F[@]}" -d opcache.file_cache="$D/full" -d opcache.log_verbosity_level=4 "$C/check.php")
(cd "$D/candidate" && P5_ENABLE=1 "$H" "${F[@]}" -d opcache.file_cache="$D/full" tools/benchmark-inference.php)
```

Use P5_ENABLE=0 for disabled, or an empty file_cache directive for unavailable. `predeclared` records the initial script and correction for an ini enumeration warning before any control observations. `corrected.sha256` predates the isolated block fill addition, `block.sha256` records the final runner. The original steady job was interrupted; do not combine a replay with it. No benchmark command writes into the archived evidence directory when using these copies.
