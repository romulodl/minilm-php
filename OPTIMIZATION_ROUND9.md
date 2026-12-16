# Round 9: cut the cost per text in the CLI

Start with the single-worker streaming command. Round 8 found little room in the current dense kernels, but a CLI process still pays for startup, model load and first-use JIT compilation. On this machine the default CLI also has a 128 MB memory limit and no active JIT. A streaming command amortizes startup and gives users clear setup errors. Keep the kernels unchanged.

Read the [shared handoff and benchmark protocol](docs/round9/protocol.md) before editing. The working tree, not HEAD, contains the Round 7 baseline.

| Phase | Deliverable | Depends on |
|---|---|---|
| [1. Streaming CLI](docs/round9/01-stream.md) | Whole-command benchmark and `bin/minilm-embed` | Round 7 |
| [2. Forked workers](docs/round9/02-workers.md) | Optional parallel throughput and verified memory sharing | Phase 1 |
| [3. Embedding cache](docs/round9/03-cache.md) | Prevent repeated large ranking calls from thrashing the cache | Round 7 |
| [4. Exact search](docs/round9/04-search.md) | Reuse the query norm and test a bounded top-K heap | Round 7 |
| [5. OPcache screens](docs/round9/05-file-cache.md) | Test source caching, then screen decoded weights | Phase 1 benchmark |

Run one phase at a time. Start with Phase 1 unless asked otherwise. Implement, benchmark and test that phase before moving on. Each phase has its own acceptance gates and can ship independently once its prerequisites are met. A failed worker or file-cache experiment must not hold up the streaming command.

For each phase, append a separate section to `OPTIMIZATION_LOG.md` with its baseline, reproducible commands, raw sample paths, test results, and pass/fail results. Mark missed gates **INCOMPLETE** and keep only verified changes. Save artifacts in the working tree; do not stage or commit them.
