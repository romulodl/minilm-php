# Round 9 benchmark and handoff protocol

## Protect the handoff

Run `git status --short --branch` and `git rev-parse HEAD` first. HEAD `3b16db0dfd3e9c1bf3f7a05ddb5ead2db3935c80` holds R5. The working tree holds R6 and R7. These changes are uncommitted and include untracked sources, tests, prompts and `docs/benchmarks/`. Round 8 added only `docs/benchmarks/round8/`. Do not use HEAD as the baseline.

Before you edit anything, copy all tracked and nonignored untracked files outside the checkout. Use `git ls-files -co --exclude-standard -z` to list them. Do not use `git archive`, because `.gitattributes` excludes `tests/` and `docs/`. Verify relative paths, SHA256s and modes. Record recovery commands. Do not reset, clean, stage, commit, switch branches or overwrite earlier work. Run experiments in isolated copies with their own autoloaders and the same read-only model files. Confirm which source paths PHP loads.

Verify these R7 hashes before and after the round:

```text
2dede00453eceea79eada424e78bfb0781b6782325a848152ada78b1b3aa4aef  models/all-minilm-l6-v2/weights.bin
066bdd58df331b87d0dc94e2894651b10cb749a4019164d6bce67fbb18f02ed8  tools/benchmark-inference.php
42027baf52f57549009c814c5c8b7cd3f43890963d4f2528c5f1fbb039d6d36e  tools/generate-dense.php
477eaf1c34f0ce0ab8755bf67c770133038a82081a05826a139da071c56ce281  src/Tensor/DenseKernel.php
32ad922b993cb47823f6319968a70508ed696feb63eb3eb73982377e800c2d4a  src/Tensor/DenseTallKernel.php
5e0daf72b8b212ff0c54d17390eb646e0778ecfd568c33d39cf8c61ce40ecf02  src/Tensor/DenseAttentionKernel.php
```

Read these first:

- the Round 7 section of `OPTIMIZATION_LOG.md`, with its reproduction commands
- the three READMEs under `docs/benchmarks/round8/`
- `README.md`, `composer.json`, `.gitattributes` and `bin/`
- `tools/benchmark-inference.php` and `tools/encode.php`
- `src/Model/MiniLM.php` and `src/Model/ModelLoader.php`
- `src/Tasks/Embeddings.php`, `src/Tasks/Similarity.php` and `src/Tensor/Vector.php`

Run `composer test`, `composer benchmark` and `composer accuracy` before and after integration. R7 passed 107 tests with 57,321 assertions and two optional skips.

## Runtime

Use Herd PHP 8.4.28 (the default `php`) for all scored runs. Use Homebrew PHP 8.5.13 at `/opt/homebrew/opt/php@8.5/bin/php` for separate diagnostics. Both load `pcntl`, `posix`, `sockets` and OPcache. Herd also loads Xdebug.

Pass all settings as `-d` flags: `XDEBUG_MODE=off`, 1G memory, CLI OPcache and a 128M tracing JIT. Verify `opcache_get_status(false)['jit']` in every configuration. Do not create or change a php.ini file. Do not install software. Wait at least three seconds after PHP writes before you time anything. Run timings serially. The only exception is the worker processes that a workload starts itself.

## Workloads and measurement

Keep `tools/benchmark-inference.php` byte-identical. Run it as a regression check for steady inference.

Add a separate harness, for example `tools/benchmark-cli.php`. It starts each command with `proc_open()`, writes the command's standard input and reads its output. It measures wall time with `hrtime(true)` from the start of the process to its exit. That time includes PHP startup, autoload, model load, warm-up, inference, output and exit. The harness hashes the output after the timer stops.

Define three fixed workloads:

- **W1, one text per process.** Embed each of the seven benchmark texts in a new process. For R7, use a minimal reference script that calls today's public API. For the candidate, use the new command with one input line. Score the sum of the seven wall times.
- **W2, seven texts in one process.** Send the same seven texts to one process.
- **W3, bulk corpus.** Send 1,000 unique texts to one command. Build the corpus with a deterministic script from text that the repo already contains. At least 5% of the texts must have 64 or more tokens. At least 1% must reach the 256-token truncation. Save the corpus in the working tree, its SHA256 and its token-length histogram under `docs/benchmarks/round9/`.

For R7, W2 and W3 use a minimal reference script. It loads the model once and calls `MiniLM::embed()` for each input line. All scripts and commands write the same output format, so that their hashes match.

Also measure two floors with the same flags: `php -r ''`, and a process that only loads the model.

All runs use a warm OS file cache. State this in the log. Each scored series has one warm-up run and ten measured runs. Report the midpoint median, the nearest-rank p95, texts per second and the output SHA256.

Run two paired comparisons. A runs the phase baseline and then the candidate. B runs the candidate and then the baseline. For CLI workloads, save labeled raw samples in `docs/benchmarks/round9/<phase>.jsonl` with the schema `[label, wall_ms, texts, workers, output_sha256]`. Cache and search use their own workloads and should record their sample schemas. Do not replace a failed comparison with a better rerun.

## Out of scope

Do not change `tools/generate-dense.php`, the generated kernels, the attention consumer, GELU, the tokenizer, pooling or the order of any arithmetic. Do not repeat the tile, unroll, packing, layout or decoder searches of earlier rounds.

An earlier review rejected these ideas. Do not pursue them:

- Quantization or reordered sums. Array fetches, guards and sum stores set the cost in PHP, and each array element takes 16 bytes whatever its type.
- A residual add inside the projection write. It saves at most about 1.9 ms of 158 ms.
- Precomputed layer-0 Q, K and V for `[CLS]`. It saves about 1% at 4 tokens and breaks the tile heights.

## Constraints

- Keep pure PHP, PHP 8.2+ support, all public signatures, the model format and lazy loading. New commands, classes, options and methods are allowed.
- `pcntl` stays optional. List it under `suggest` in `composer.json`. The library must not require an extension that `composer.json` does not require.
- Add no Composer dependencies, FFI, native helpers, embeddings cached between runs, skipped work or benchmark-specific paths.
- Keep every existing result bit for bit. The seven-input SHA256 must stay `3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57`.
- Do not relax tests or tolerances.

For PHP paths a phase touches, run the relevant fallback tests with CLI OPcache off, JIT off, restricted OPcache status and disabled `opcache_get_status`.

Before each phase, preserve the current working tree and record its actual baseline. For Phase 2, compare the worker path against the accepted Phase 1 command as well as any R7 regression checks. Append results to `OPTIMIZATION_LOG.md` by phase. A missed gate blocks that candidate, not any other phase.
