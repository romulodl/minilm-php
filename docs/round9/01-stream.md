# Phase 1: whole-command benchmark and streaming CLI

Use the [shared protocol](protocol.md). This phase is complete without workers, cache changes, search changes or generated weights.

### 1. Measure the whole command

Build the harness, the reference scripts and the corpus first. Split the cost of one text per process into its parts. Repeat this split on PHP 8.5.13 as a diagnostic. Also run W2 once with the default CLI configuration and no flags, to show what a user gets without setup.

### 2. Add a stream command

Add `bin/minilm-embed` and register it in `composer.json`. Requirements:

- The command reads one text per line from standard input. An empty line is an empty text. Add an option for JSON Lines input, so that a text can contain newlines.
- It writes one JSON array per input line, in input order. Set `serialize_precision` to -1 inside the command, so that each double reads back bit for bit. Add the `Embeddings::toBinary()` format as an option.
- It loads the model once. Do not warm up the model.
- It streams. Its memory must not grow with the number of input lines. Prove this with a test that streams many lines through a stub embedder, and with W3.
- On invalid input, it exits with a nonzero status and reports the line number. It never skips a line silently.
- At start, it checks the memory limit. Fail with a clear message and show the flags needed to run the command.
- At start, it checks the JIT status. If the JIT is off, it prints one warning line to standard error with the `-d` flags from the README. Do not re-exec.

Drain stdout and stderr while feeding stdin so the harness cannot deadlock on full pipes. Reject nonzero exit, missing or extra output, and hash mismatches. Define how binary inputs and outputs are framed in the README.

**Gates.** Exact vectors in input order for W1–W3, W3 at most 102% of the R7 reference, and steady inference at most 102% of fresh R7. W1 and W2 are reported without a speed gate. Run two paired comparisons. Report the W1 cost split on both PHP versions and test order, empty inputs and lines, JSONL with embedded newlines, invalid input, exact round trips, memory limits, the JIT warning and bounded streaming with a stub.
