# Round 9 Phase 5

No production change. [Results and gates](report.md) · [Reproduction](reproduce.md) · [Plan](plan.md) · [Correction](amendment.md) · [Conditional plan](full-cache/plan.md) · [Recomputed statistics](results.txt).

Run `python3 docs/benchmarks/round9/phase5/scripts/report.py` from the project root. Raw JSONL uses tagged arrays. `config` records side and effective settings. `process` holds comparison, observation, side, text index, `[wall ms, stdout SHA256, exit, stderr]` and optional measurements. `sum` has observation totals and combined hashes. Side 0 is the reference. Index -1 is setup, 0 is warmup, 1 to 10 are measured. `files` maps paths to logical bytes, allocated bytes, modification and access time. Block memory arrays are live, reserved, peak live, peak reserved, Darwin peak RSS in bytes and OPcache used bytes. `rss` is ps KiB. Full-cache check output intersperses bare SHA256 lines with JSON arrays. No generated model files or cache binaries are included.
