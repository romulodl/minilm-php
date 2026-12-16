# Phase 4: make exact similarity search cheaper

Use the [shared protocol](protocol.md). This phase does not depend on the CLI, workers or cache changes.

Compute the query norm once without changing arithmetic order or scores. Separately screen a bounded heap for top K, preserving corpus order for ties. Retain the full sort for null and return an empty list for zero, preserving existing input validation. Defer the unit-vector API.

**Gates.** At least 1.30× for top 10 on 100,000 seeded unit vectors and at most 2% slowdown for null in both comparisons. Confirm identical scores and result order, including ties at the cutoff, zero, null and K larger than the corpus. Report norm-only and heap results separately.
