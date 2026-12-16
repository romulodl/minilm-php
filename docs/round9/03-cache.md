# Phase 3: stop repeated rank calls from thrashing the cache

Use the [shared protocol](protocol.md). This phase does not depend on the CLI or workers.

Preserve LRU behavior for calls whose working set fits. For larger `embedMany()` or `rank()` calls, prevent a sequential scan from evicting every useful entry. Keep cache capacity and exact results.

**Gate.** At least 999 hits per repeated call after the first when ranking 2,000 unique documents with the default cache. Count actual hits and misses. Test alternating large corpora, a one-off large scan followed by small calls, repeated documents, disabled caching and existing LRU cases. Report hit and miss counts in two paired runs, and reject designs that meet the repeat gate by indefinitely retaining stale entries.
