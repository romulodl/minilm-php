# Phase 2: opt-in forked workers

Start after [Phase 1](01-stream.md). Use the [shared protocol](protocol.md). Keep the Phase 1 command unchanged if the worker prototype fails.

### 3. Fork after load and warm-up

Add an opt-in `--workers N` option. The default stays 1.

- The parent loads the model. Then it embeds a short warm-up text and a warm-up text of at least 64 tokens. Choose inputs that exercise the optional kernels, then verify coverage and first-job cost instead of assuming both inputs compile every hot trace. Then the parent forks the workers with `pcntl_fork()`.
- Each child starts with the parent's memory, so it skips the model load and the JIT warm-up. Confirm that the first texts in a child run at warm speed. Compare the JIT buffer use in a child before and after its work.
- Copy-on-write should keep the weight pages shared, because PHP writes reference counts to array headers and leaves element data alone. Measure the private memory of each child with a method that does not count shared pages twice, for example `vmmap -summary` or `footprint`. Explain what the method counts. PHP peak bytes cannot show sharing.
- Compare at least two ways to share the work, for example fixed round-robin and a shared queue over pipes or sockets. Long texts cost much more than short ones, so fixed shares can leave workers idle. Charge all communication between processes to the timer.
- The parent writes the results in input order. Its reorder buffer must have a fixed bound.
- If a child fails, the command exits with a nonzero status and reports the line. On SIGINT or SIGTERM, the parent stops all children. Leave no zombie processes.
- Without `pcntl`, for example on Windows or with `-d disable_functions=pcntl_fork`, the command runs one worker. It prints a warning when `--workers` is more than 1.
- Measure every worker count from 1 to 10. Report throughput for each count. Recommend a value in the README. Do not make it the default.

Caution: OPcache normally maps its memory as shared, so the children can share the opcode cache and the JIT buffer. Several children can then compile traces at the same time. Check the mapping on this build. Run W3 at the recommended worker count at least 20 times with the JIT on, and check every hash. Report any crash, warning or JIT error.

**Gates.** Exact W1–W3 output at every worker count, at least 3.00× W3 throughput over the Phase 1 one-worker command, each worker private memory at most 25% of the warmed parent resident memory, and no steady regression beyond 2%. Report aggregate process-group memory without double-counting shared pages, including parent and private worker memory. If the group footprint cannot be measured reliably, label it unmeasured and do not claim a sharing win.

Run two paired comparisons and report throughput for counts 1–10. Test 1, 2 and 10 workers, more workers than texts, child failures, signals, and the fallback without `pcntl`. Worker support must not change the default one-worker mode.
