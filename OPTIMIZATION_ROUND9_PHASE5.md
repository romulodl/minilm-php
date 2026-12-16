Implement Round 9 Phase 5: optional OPcache file-cache screens.

Read these files first:

- OPTIMIZATION_ROUND9.md
- docs/round9/protocol.md
- docs/round9/05-file-cache.md
- docs/round9/01-stream.md
- OPTIMIZATION_LOG.md, especially Rounds 6 and 7 and
  Round 9 Phases 1, 2, 3 and 4
- README.md
- composer.json
- .gitattributes
- bin/minilm-embed
- tools/benchmark-inference.php
- tools/benchmark-cli.php
- tools/benchmark-cache.php
- tools/benchmark-search.php
- tools/cli-reference.php
- tools/cli-corpus.php
- tools/encode.php
- tools/generate-dense.php
- src/Model/ModelLoader.php
- src/Model/MiniLM.php
- src/Tensor/Matrix.php
- src/Tensor/ProjectionBlocks.php
- src/Layers/LinearProjections.php
- src/Layers/Encoder.php
- src/Layers/Attention.php
- src/Layers/FeedForward.php
- src/Tasks/Embeddings.php
- src/Tasks/Similarity.php
- src/Cli/
- Existing model loading, weight conversion, projection,
  inference, CLI and worker tests
- docs/benchmarks/round8/README.md
- docs/benchmarks/round8/php8428/README.md
- docs/benchmarks/round8/php85/README.md
- docs/benchmarks/round9/README.md
- docs/benchmarks/round9/phase1-interleaved/README.md
- docs/benchmarks/round9/phase2/README.md
- docs/benchmarks/round9/phase3/README.md
- docs/benchmarks/round9/phase4/README.md
- docs/benchmarks/round9/phase4/report.md
- docs/benchmarks/round9/phase4/reproduce.md

Inspect the existing implementation, benchmark methodology,
accepted results and tests before designing anything.

This is the final phase of Round 9.

Do not start another optimization round.

============================================================
BACKGROUND
============================================================

MiniLM-PHP is a pure PHP implementation of
all-MiniLM-L6-v2.

Round 7 optimized inference and model loading.

Round 8 investigated additional kernel optimizations and
found little remaining room in the existing dense kernels.

Round 9 has focused on reducing practical application-level
costs without changing inference arithmetic.

Phase 1 implemented the streaming embedding CLI.

Its original A/B comparisons remain INCOMPLETE, but a
separately authorized, predeclared interleaved C/D
acceptance campaign passed.

Phase 2 implemented optional forked workers.

It achieved approximately 4.21–4.23x bulk throughput with
10 workers while preserving exact embedding results.

Phase 3 implemented scan-resistant embedding caching.

It achieved:

- 999 document cache hits on repeated ranking calls over
  2,000 unique documents.
- One additional query cache hit.
- 1,001 model inference calls instead of 2,001.
- Approximately 1.93–1.94x repeated-ranking speedup.
- Preserved ordinary LRU behavior and cache capacity.

All 14 Phase 3 acceptance gates passed.

Phase 4 optimized exact similarity search over precomputed
vectors.

It achieved:

- 2.041x top-10 search speedup in comparison A.
- 2.030x top-10 search speedup in comparison B.
- 20.81% faster full ranking in A.
- 21.95% faster full ranking in B.
- Incremental peak search memory reduced from
  47,070,568 bytes to 146,312 bytes.
- Exact score, index and tie-breaking preservation.
- Unchanged inference arithmetic.

All 20 Phase 4 acceptance gates passed.

The accepted Phase 4 implementation reuses the query norm
and uses a bounded SplMinHeap for sufficiently small K.

Do not revisit these optimizations.

Phase 5 investigates whether CLI startup and model loading
can benefit from OPcache's persistent file cache.

This phase contains TWO SEPARATE EXPERIMENTS:

Experiment A:
    Cache compiled PHP source code using
    opcache.file_cache.

Experiment B:
    Screen generated immutable PHP arrays for decoded
    model weights using opcache.file_cache.

Experiment A does not require Experiment B.

Experiment B must begin with a single-block feasibility
screen, not a complete implementation.

A valid outcome is that neither optimization is retained.

This is an evidence-driven investigation, not a requirement
to ship another production optimization.

============================================================
HANDOFF AND SAFETY
============================================================

The current working tree contains the accepted Round 7,
Round 9 Phase 1, Phase 2, Phase 3 and Phase 4 implementations.

HEAD does not contain these changes.

The expected HEAD from the previous phase is:

3b16db0dfd3e9c1bf3f7a05ddb5ead2db3935c80

Verify the actual current state rather than assuming it.

Follow the complete handoff procedure in protocol.md before
editing anything.

1. Record:

       git status --short --branch
       git rev-parse HEAD

2. Enumerate every tracked and nonignored untracked file:

       git ls-files -co --exclude-standard -z

3. Create a NEW external recovery snapshot.

   Do not rely on an old Phase 3 or Phase 4 snapshot still
   being available.

4. Copy every enumerated file, preserving relative paths
   and file modes.

5. Verify:

   - Exact relative path set.
   - SHA256 of every file.
   - File modes.
   - File count.

6. Record recovery commands.

7. Verify every protected hash from protocol.md.

8. Record hashes of the accepted implementations, including:

   - src/Model/ModelLoader.php
   - src/Model/MiniLM.php
   - src/Tensor/ProjectionBlocks.php
   - src/Tensor/Vector.php
   - src/Tasks/Embeddings.php
   - src/Tasks/Similarity.php
   - src/Cli/
   - bin/minilm-embed
   - tools/benchmark-inference.php
   - tools/benchmark-cli.php
   - tools/benchmark-cache.php
   - tools/benchmark-search.php
   - Existing Phase 3 and Phase 4 tests.
   - Relevant model-loading and projection tests.

9. Preserve every prior benchmark artifact.

10. Create isolated experimental copies from the actual
    working tree.

11. Give each copy an independent Composer autoloader.

12. Verify which source paths PHP actually loads using
    reflection and appropriate runtime diagnostics.

13. Use the same read-only model files.

14. Verify that the isolated copies can actually load the
    model before beginning measurements.

    A previous phase initially created an incorrect nested
    model symlink because model metadata was already tracked.

    Avoid repeating that mistake.

Do not use HEAD as the baseline.

Do not stage, commit, reset, clean or switch branches.

Do not overwrite existing artifacts.

Do not install software.

Do not edit php.ini.

Do not change system-wide or Herd configuration.

Do not modify existing model files.

Do not delete or invalidate unrelated OPcache caches.

Do not use a shared system cache directory.

All experimental generated files and OPcache directories
must be private to this investigation.

Use explicit, unique external temporary directories.

Do not recursively remove anything outside a directory
created and verified by this investigation.

Do not introduce generated model-weight files into Git.

Do not place large generated PHP weight files or OPcache
binary files in the working tree.

============================================================
PROTECTED HASHES
============================================================

Verify these hashes before and after the investigation.

models/all-minilm-l6-v2/weights.bin

2dede00453eceea79eada424e78bfb0781b6782325a848152ada78b1b3aa4aef

tools/benchmark-inference.php

066bdd58df331b87d0dc94e2894651b10cb749a4019164d6bce67fbb18f02ed8

tools/generate-dense.php

42027baf52f57549009c814c5c8b7cd3f43890963d4f2528c5f1fbb039d6d36e

src/Tensor/DenseKernel.php

477eaf1c34f0ce0ab8755bf67c770133038a82081a05826a139da071c56ce281

src/Tensor/DenseTallKernel.php

32ad922b993cb47823f6319968a70508ed696feb63eb3eb73982377e800c2d4a

src/Tensor/DenseAttentionKernel.php

5e0daf72b8b212ff0c54d17390eb646e0778ecfd568c33d39cf8c61ce40ecf02

The accepted Phase 4 Similarity.php implementation must
remain unchanged.

Its expected SHA256 is:

84d415a5dd3dcee6c735da461f77587f80166e3bde7f8098227888c2ced09e32

Also inspect:

    docs/benchmarks/round9/phase4/integrated.sha256

Verify the accepted Phase 3 and Phase 4 hashes recorded
there.

If protected hashes differ unexpectedly, investigate and
report the discrepancy before proceeding.

============================================================
RUNTIME
============================================================

Use Herd PHP 8.4.28 for ALL scored comparisons.

Use Homebrew PHP 8.5.13 for separate diagnostics and the
required PHP 8.5 block-screen report.

Expected Homebrew executable:

    /opt/homebrew/opt/php@8.5/bin/php

Verify both executable paths and versions.

Under normal scored conditions use:

    XDEBUG_MODE=off
    -d memory_limit=1G
    -d opcache.enable_cli=1
    -d opcache.jit=tracing
    -d opcache.jit_buffer_size=128M

The previous Phase 4 authorization for 1536M applied ONLY
to the synthetic 100,000-vector search benchmark.

It is NOT authorization to increase memory limits for
Phase 5.

Use 1G throughout Phase 5 unless a specific higher limit
is separately authorized.

If the proposed generated-weight workflow cannot operate
within the specified memory limit, record the evidence and
investigate a legitimate bounded-memory implementation.

Do not silently increase the memory limit.

Verify actual runtime settings with:

    PHP_BINARY
    PHP_VERSION
    ini_get(...)
    opcache_get_configuration()
    opcache_get_status(false)

Record, where available:

- PHP version.
- PHP binary.
- Loaded configuration files.
- Loaded extensions.
- Xdebug mode.
- OPcache extension availability.
- opcache.enable.
- opcache.enable_cli.
- opcache.memory_consumption.
- opcache.interned_strings_buffer.
- opcache.max_accelerated_files.
- opcache.jit.
- opcache.jit_buffer_size.
- Actual JIT enabled/on state.
- Actual JIT kind.
- JIT buffer size and free bytes.
- opcache.file_cache.
- opcache.file_cache_only.
- opcache.file_cache_consistency_checks.
- opcache.validate_timestamps.
- opcache.revalidate_freq.
- opcache.file_update_protection.
- opcache.restrict_api.
- Relevant platform characteristics.

Do not assume a requested setting is active merely because
PHP accepted a -d flag.

Verify that the tracing JIT remains active during every
scored configuration.

Wait at least three seconds after PHP source writes before
timing or filling a file cache.

Run all timing workloads serially.

Do not use forked workers to accelerate benchmarks.

Do not run unrelated performance experiments.

Use a warm OS filesystem cache, as required by protocol.md.

Do not flush global filesystem caches.

Do not change CPU configuration or system scheduling.

============================================================
PRIMARY INVESTIGATION
============================================================

Before implementing any production change:

1. Trace the current CLI startup path.

   Identify:

   - PHP startup.
   - Composer autoload initialization.
   - Runtime validation.
   - Model discovery.
   - Configuration loading.
   - Tokenizer construction.
   - ModelLoader construction.
   - Weight file opening.
   - Weight decoding.
   - Projection construction.
   - Generated dense kernel loading.
   - Encoder construction.
   - First inference.
   - JIT warm-up.
   - Output formatting.
   - Process shutdown.

2. Trace the actual model-loading call graph.

   Identify which methods perform:

   - Metadata parsing.
   - Binary reads.
   - Weight validation.
   - F32 decoding.
   - Paired decoding.
   - Projection-block construction.
   - Matrix construction.
   - Lazy decoding.
   - Reopening file handles after a fork.

3. Determine which weights are eagerly and lazily loaded.

4. Determine the exact Round 7 projection memory layout.

5. Determine why the largest relevant Round 7 block
   contains 387,072 floats.

   Do not assume that an arbitrary contiguous 387,072-float
   range in weights.bin represents the correct block.

   Inspect and reproduce the actual R7 block layout.

6. Measure how much process startup is currently attributable
   to PHP source loading and compilation.

7. Measure which generated PHP source files contribute most
   to startup.

8. Determine what OPcache file caching actually persists on
   this PHP build.

9. Determine what it does not persist.

10. Determine how the file cache interacts with:

    - CLI processes.
    - Shared-memory OPcache.
    - The tracing JIT.
    - First-use JIT compilation.
    - PHP immutable constant arrays.
    - Absolute source paths.
    - File timestamps.
    - Source modification checks.
    - Binary consistency checks.
    - Different PHP versions.
    - Separate processes.

11. Determine the approximate maximum achievable benefit
    from eliminating the source compilation work alone.

12. Determine whether the evidence justifies investigating
    decoded-weight caching beyond the mandatory block screen.

Use isolated diagnostic copies for instrumentation.

Do not add permanent profiling counters to production code.

Do not assume that a generated PHP file automatically
produces an immutable OPcache-backed array.

Verify the behavior on the actual runtime.

Do not assume that enabling opcache.file_cache removes
first-use JIT compilation.

Do not assume that an existing cache file was actually
consumed by a later process.

Collect evidence.

============================================================
BENCHMARK METHODOLOGY
============================================================

Follow docs/round9/protocol.md.

Also inspect the accepted interleaved methodology from:

    docs/benchmarks/round9/phase1-interleaved/

This phase is particularly sensitive to startup noise
because the expected source-compilation benefit may be
only a few milliseconds.

Use a prospective, predeclared interleaved paired design
where applicable.

Create a new artifact directory:

    docs/benchmarks/round9/phase5/

Save the benchmark plan BEFORE running scored comparisons.

The plan must define:

- Exact baseline.
- Exact candidate.
- PHP executable.
- Runtime flags.
- Cache settings.
- Cache directory construction.
- Cache lifecycle.
- Number of warm-ups.
- Number of measured observations.
- Exact execution scheduling.
- Observation pairing.
- Definition of a series.
- Definition of an independent comparison.
- Median calculation.
- p95 calculation.
- Speedup calculation.
- Percentage improvement calculation.
- Regression calculation.
- Noise estimation.
- Source-cache acceptance rule.
- Decoded-block screen rule.
- Full decoded-weight acceptance rule.
- Correctness requirements.
- Memory requirements.
- Which observations are scored.
- Which observations are diagnostic only.
- Stop conditions.

For every scored series use:

- One warm-up.
- Ten measured observations.
- Midpoint median.
- Nearest-rank p95.
- All raw samples retained.

Report separate paired comparisons.

Comparison A:

    Baseline, then candidate.

Comparison B:

    Candidate, then baseline.

Prefer interleaving at the observation level.

For example:

    A0: baseline warm-up, candidate warm-up
    A1: baseline observation 1, candidate observation 1
    ...
    A10: baseline observation 10, candidate observation 10

    B0: candidate warm-up, baseline warm-up
    B1: candidate observation 1, baseline observation 1
    ...
    B10: candidate observation 10, baseline observation 10

Use fresh PHP processes for independent startup and file
cache measurements.

For W1, follow the Phase 1 definition precisely.

One observation consists of seven independent CLI
processes, one per benchmark text.

Score the sum of their wall times.

Use the same seven input texts in the same order.

Do not benchmark a seven-text batch as a substitute for W1.

Where useful, use adjacent baseline/candidate process
pairs within each W1 observation to reduce timing drift.

Predeclare the exact scheduling before running it.

Use separate cache directories for each independent cached
series and PHP version.

Do not accidentally create a new empty file-cache directory
for every measured observation.

The scored warm-cache candidate must reuse an already
filled private directory within its series.

Measure the cache-fill process separately.

Do not mix the fill process into warm-cache timing.

Do not omit the fill cost from the report.

Use wall-clock timing with hrtime(true).

For end-to-end CLI measurements:

- Start timing immediately before proc_open().
- Include PHP startup.
- Include source loading.
- Include OPcache file-cache processing.
- Include model loading.
- Include cache discovery and matching.
- Include validation.
- Include required weight hashing.
- Include inference.
- Include output.
- Include shutdown.
- Stop timing when the process exits.

Perform benchmark-side output validation and hashing
after the timer stops.

Avoid timing unrelated benchmark bookkeeping.

Record process exit codes and stderr.

Do not accept output from failed processes.

Do not change the command's output format to make one
configuration faster.

Do not compare different source implementations when
testing a runtime flag.

For the source-cache experiment, both sides should run
byte-identical application source.

Where possible, use the same absolute source path for
both runtime configurations to eliminate path-related
differences.

Verify that the uncached side cannot consume the candidate
file cache.

For the decoded-weight experiment, use independent isolated
copies of the baseline and candidate.

Verify that neither copy accidentally autoloads the other.

Use the same read-only model files.

Do not run timing workloads concurrently.

Do not silently remove outliers.

Do not replace unfavorable comparisons with favorable
reruns.

Do not average a failed comparison with a passing one to
claim acceptance.

If a methodology correction is necessary:

- Preserve the original results.
- Explain the error.
- Mark the original comparison appropriately.
- Predeclare fresh labels and corrected methodology.
- Do not treat an unfavorable result alone as a
  methodology error.

============================================================
NOISE AND ACCEPTANCE RULES
============================================================

Startup measurements are noisy.

The earlier Phase 1 campaign established that process
scheduling and machine drift can obscure relatively small
improvements.

Before scoring the source-cache recommendation, perform
identical-code controls.

Compare the baseline against itself under identical runtime
settings and separate process launches.

Measure:

- Distribution of paired wall-time differences.
- Median difference.
- Median absolute deviation.
- Relative dispersion.
- Directional consistency.
- Variation across independent comparisons.
- Any observed systematic ordering bias.

Use the results to establish a prospective, quantitative
noise criterion before scoring Experiment A.

The criterion must be defensible and sufficiently
conservative to avoid recommending an optimization based
on measurement noise.

Explicitly predeclare how the noise threshold is derived.

Consider reporting paired confidence intervals or
resampling diagnostics where useful, without adding
dependencies.

Do not impose an arbitrary large minimum percentage that
would automatically reject the approximately 6 ms source
compilation opportunity identified in Round 6.

Do not define the noise threshold after seeing the
candidate's performance.

Source-cache acceptance requires a repeatable improvement
beyond measured noise in BOTH independent comparisons.

A faster pooled average is not sufficient.

For all performance reporting use:

    speedup = baseline_median / candidate_median

    improvement_percent =
        100 * (1 - candidate_median / baseline_median)

    regression_percent =
        100 * (candidate_median / baseline_median - 1)

Use unrounded values for decisions.

When the specification describes a percentage reduction
in elapsed time, use the elapsed-time ratio, not a rounded
speedup label.

For the decoded-block screen, use the conservative
interpretation of at least 30% faster:

    cached_require_median / R7_decode_median <= 0.70

Equivalent speedup:

    >= 1.428571428571...

For a retained full decoded-weight implementation:

    candidate_W1_median / baseline_W1_median <= 0.90

independently in both comparisons.

For steady inference:

    candidate_steady_median / baseline_steady_median
        <= 1.02

independently in both comparisons.

Document these interpretations in the predeclared plan.

============================================================
EXPERIMENT A: OPCACHE FILE CACHE FOR PHP SOURCE
============================================================

Objective:

Determine whether enabling opcache.file_cache reduces
the wall time of the existing single-worker CLI.

This experiment requires NO production code changes.

The candidate differs only by an explicit runtime flag
pointing to a private OPcache file-cache directory.

Baseline:

    XDEBUG_MODE=off
    php
      -d memory_limit=1G
      -d opcache.enable_cli=1
      -d opcache.jit=tracing
      -d opcache.jit_buffer_size=128M
      -d opcache.file_cache=
      bin/minilm-embed

Candidate:

    XDEBUG_MODE=off
    php
      -d memory_limit=1G
      -d opcache.enable_cli=1
      -d opcache.jit=tracing
      -d opcache.jit_buffer_size=128M
      -d opcache.file_cache=PRIVATE_DIRECTORY
      bin/minilm-embed

Use the appropriate existing CLI input and output options.

Verify effective runtime settings rather than assuming the
empty baseline value disabled all persistent file caching.

Do not use:

    opcache.file_cache_only=1

as the primary candidate.

It may change shared-memory and JIT behavior and would
not be equivalent to the intended experiment.

Keep default consistency checks enabled for all scored
runs.

Keep default timestamp validation behavior.

Do not disable safety checks to manufacture a performance
gain.

Do not preload application code.

Do not change the CLI implementation.

Do not change source code layouts.

Do not add generated combined source files.

Do not modify the Composer autoloader.

Do not add an optimized class map as an unrelated
optimization.

------------------------------------------------------------
A1. Cache feasibility and verification
------------------------------------------------------------

Create a unique private cache directory.

Verify:

- Directory exists.
- Directory is writable by the current user.
- Directory is not world-writable.
- Directory is initially empty.
- PHP accepts the configured absolute path.
- OPcache actually creates cache files.
- Cache artifacts correspond to expected PHP sources.
- A second fresh process encounters the filled cache.
- Correct JIT configuration remains active.
- CLI output remains exact.

Collect evidence of actual file-cache use through
available non-invasive mechanisms.

Inspect:

- Cache directory tree.
- Number of files.
- Total logical bytes.
- Allocated disk bytes where available.
- Relevant timestamps.
- Expected OPcache system/version subdirectories.
- Cache-file mapping to source files.
- Effective runtime settings.
- Available OPcache statistics.
- Any relevant diagnostics available on the installed
  machine.

Do not claim that OPcache hits occurred solely because
a cache directory exists.

If direct file-cache hit counters are unavailable, explain
what evidence supports the conclusion and what cannot
be verified directly.

Do not install tracing software.

Do not change system security settings.

------------------------------------------------------------
A2. Source-loading cost attribution
------------------------------------------------------------

Measure diagnostic workloads separately:

1. Empty PHP process.

2. Composer autoload only.

3. Loading the relevant model and CLI classes without
   inference where practical.

4. Loading generated DenseKernel.php.

5. Loading generated DenseTallKernel.php.

6. Loading generated DenseAttentionKernel.php.

7. Model construction without embedding.

8. First embedding.

9. Subsequent embeddings in the same process.

10. Complete W1 CLI workload.

Measure these with and without a warm source file cache.

Determine how much time is saved in:

- PHP startup.
- Source loading.
- Parsing.
- Opcode compilation.
- Source-cache reading.
- Model loading.
- First-use JIT compilation.
- Actual inference.

Do not double-count overlapping costs.

Do not report the difference between two noisy measurements
as an exact attribution without qualification.

Identify whether the original dense-source compilation
cost from Round 6 remains relevant on the current runtime.

Investigate why an observed source-loading improvement may
or may not translate into end-to-end CLI improvement.

------------------------------------------------------------
A3. Cache-fill cost
------------------------------------------------------------

For each cached series, before the ordinary warm-up:

- Start with a fresh, empty private directory.
- Execute the process necessary to populate the cache.
- Record its wall time.
- Record its output SHA256.
- Record its exit status.
- Record its stderr.
- Record the number and size of files generated.
- Verify that all relevant sources have been cached.

If one input does not exercise all source paths, define
a deterministic fill sequence and report its total cost.

Do not silently warm application paths outside the reported
fill procedure.

Compare:

- Empty cache first use.
- Warm cache second use.
- Ordinary uncached process.

Estimate the break-even number of CLI invocations if the
warm cache has a measurable benefit.

Include cache generation and first-use overhead in this
calculation.

------------------------------------------------------------
A4. Primary scored W1 comparison
------------------------------------------------------------

Use the accepted Phase 1 seven texts.

Each observation consists of seven fresh processes.

Each process embeds one text.

Use the current accepted single-worker CLI.

Do not use the old pre-CLI R7 reference command as the
primary baseline.

Compare the current CLI with and without source file
caching.

Run predeclared comparisons A and B.

For each series:

- One warm-up.
- Ten measured observations.
- Raw individual process times.
- Raw summed W1 times.
- Median.
- p95.
- Texts per second.
- Output SHA256.
- Speedup.
- Absolute milliseconds saved.
- Percentage improvement.
- Paired noise diagnostics.

Require exact output equivalence.

Require performance beyond the predeclared noise threshold
in BOTH comparisons to recommend the source file cache.

------------------------------------------------------------
A5. Secondary CLI diagnostics
------------------------------------------------------------

Measure the effects on:

W2:

    Seven benchmark texts sent to one CLI process.

W3:

    The existing deterministic Phase 1 bulk workload,
    where practical and justified.

These are diagnostics unless explicitly declared otherwise.

Do not repeat the complete Phase 1 or Phase 2 acceptance
campaign.

The primary purpose is to understand whether the source
file cache meaningfully affects short-lived processes and
whether the benefit becomes negligible as workload size
increases.

Do not claim a bulk inference speedup based on startup
improvements.

------------------------------------------------------------
A6. Source-cache correctness and usability
------------------------------------------------------------

Test:

- Fresh cache directory.
- Warm cache directory.
- Repeated fresh processes.
- Empty input.
- Single input.
- Multiple inputs.
- JSONL input.
- Binary output.
- UTF-8 and Unicode input.
- Invalid input.
- Missing optional process-control functions.
- CLI operation with one worker.
- Representative existing worker correctness tests.

Investigate behavior in isolated copies when:

- The cache path is missing.
- The cache path is not writable.
- The cache is empty.
- A source file changes.
- An application checkout moves.
- Different PHP versions use separate directories.

Use safe copies of source files for invalidation checks.

Do not modify production source merely to test invalidation.

Do not weaken timestamp validation.

Do not treat an invalid OPcache path silently disabling the
cache as evidence of a successful cached configuration.

------------------------------------------------------------
A7. Source-cache decision
------------------------------------------------------------

If Experiment A passes:

- Recommend opcache.file_cache as an optional CLI runtime
  configuration in README.md.
- Document a private writable cache directory.
- Provide an explicit working shell example.
- Explain the first-use population cost.
- Explain that the JIT must still warm up.
- Explain that the optimization is most relevant to
  short-lived PHP processes.
- Report actual measured gains.
- State the tested PHP version.
- Explain disk usage.
- Explain basic cache lifecycle considerations.
- Do not enable it automatically.
- Do not require changes to php.ini.
- Do not change the PHP library or CLI implementation.

If Experiment A does not pass:

- Do not recommend it in the README.
- Preserve the measurements.
- Explain why the gain was insufficient, noisy or negative.
- Mark the source-cache recommendation INCOMPLETE.
- Continue to the mandatory Experiment B block screen,
  because it is an independent investigation.

============================================================
EXPERIMENT B: DECODED WEIGHTS THROUGH OPCACHE FILE CACHE
============================================================

Objective:

Determine whether an immutable generated PHP array, loaded
from an OPcache file cache in a fresh process, is materially
faster than the existing Round 7 binary decoder.

This is an EXPERIMENT.

Do not build a complete decoded-weight cache before the
single-block screen passes.

Do not modify production ModelLoader.php before completing
the block screen.

Do not generate an entire model's PHP arrays for the
initial screen.

Do not implement a public generated-weight cache API
before evidence supports it.

------------------------------------------------------------
B1. Understand the Round 7 decoder
------------------------------------------------------------

Inspect the actual implementation.

Determine:

- Exact binary format.
- Byte order.
- Tensor offsets.
- Projection-block segmentation.
- Paired float representation.
- Any integer or packed representations.
- Matrix dimensions.
- Physical PHP array shape.
- Array key order.
- Ownership and sharing.
- Lazy-loading behavior.
- Which arrays the hot dense kernels consume.
- How the existing decoder reconstructs those arrays.
- Which operation is responsible for the largest cost.

Identify the exact largest Round 7 block containing
387,072 floats.

Record:

- Model SHA256.
- Tensor names.
- Source byte ranges.
- Dimensions.
- Segment ordering.
- Number of floats.
- Number of PHP array elements.
- Final PHP representation.
- SHA256 of the source bytes.
- SHA256 of the decoded representation.
- SHA256 after round-tripping to F32 source order.

Do not assume that the final PHP array contains exactly
387,072 separate PHP floats if the R7 implementation uses
a packed representation.

Follow the actual implementation.

Do not replace the R7 decoder with a slower naive unpack
baseline.

The comparison must use the exact accepted R7 decoding
path and representation.

------------------------------------------------------------
B2. Generate ONE representative PHP array file
------------------------------------------------------------

Generate exactly one experimental PHP source file for the
largest relevant Round 7 block, using var_export() as
required by docs/round9/05-file-cache.md.

The generated file should return the required constant
array representation.

Use a private external directory.

Use deterministic generation.

Record:

- Generator source.
- Generator command.
- Source model SHA256.
- Input block SHA256.
- PHP version.
- serialize_precision.
- Generated source SHA256.
- Generated source size.
- Generation wall time.
- Generation peak memory.
- Exact representation.
- Resulting OPcache binary size.

Do not use:

- JSON instead of PHP source.
- serialize()/unserialize() as the primary alternative.
- A custom binary format.
- Reduced precision.
- A different projection layout.
- A generated function that computes weights at runtime.
- A different inference algorithm.
- A native extension.
- An external dependency.

The point of this experiment is specifically to test
whether OPcache can persist a suitable constant PHP array.

Ensure numeric values round-trip exactly.

Do not assume var_export() maintains every required bit.

Verify.

------------------------------------------------------------
B3. Exact block correctness
------------------------------------------------------------

Before timing:

1. Decode the block through the accepted R7 implementation.

2. Generate the corresponding PHP array file.

3. Load it directly.

4. Populate the OPcache file cache.

5. Load it from a fresh PHP process.

6. Compare the results.

Verify:

- Array structure.
- Keys.
- Key ordering.
- Array length.
- Element types.
- Every element.
- Exact represented values.
- Relevant IEEE-754 representations.
- Original source F32 byte sequence.
- Original R7 projection ordering.

Do not use floating-point tolerances.

Do not rely on only the first and last values.

Do not use sampled validation in place of complete
element comparison.

Verify all values against the original F32 source bytes.

If the packed representation contains bit patterns that
need special handling, investigate them explicitly.

Where relevant investigate:

- Signed zero.
- NaN.
- Infinity.
- Integer representation.
- Negative integer values.
- Endianness.
- 64-bit integer boundaries.

Do not introduce a representation change merely to make
var_export() convenient.

If exact representation cannot be preserved, stop the
experiment and report why.

------------------------------------------------------------
B4. Verify actual OPcache storage
------------------------------------------------------------

Before scoring the generated block, confirm that:

- The generated PHP file is old enough to be cached.
- OPcache accepts it.
- Its size is compatible with effective runtime settings.
- It is not excluded by opcache.max_file_size.
- It is not excluded by blacklist configuration.
- The cache population process succeeds.
- A file-cache artifact is generated.
- The artifact is subsequently usable by a fresh process.
- The returned array is correct.
- The tracing JIT remains active.

Determine whether:

- The constant array is represented as an immutable
  OPcache array.
- The array is copied into normal PHP-managed memory.
- Loading triggers per-element fixups.
- Loading triggers a full parse or compile.
- The cache entry is being silently bypassed.
- The generated file exceeds an OPcache resource limit.
- Returning or assigning the array creates a copy.
- Passing it into the existing Matrix or projection
  representation triggers copy-on-write.

Use available runtime information and isolated diagnostics.

Do not claim immutable sharing or zero-copy loading without
evidence.

Do not treat PHP live memory alone as proof.

Measure actual process resident memory separately.

------------------------------------------------------------
B5. Single-block performance screen
------------------------------------------------------------

This is the mandatory STOP/GO screen.

Compare:

Baseline:

    The actual Round 7 decoder for the selected
    387,072-float block.

Candidate:

    require of the generated PHP file with an already
    populated OPcache file cache.

Use:

- Fresh PHP processes.
- Warm OS filesystem cache.
- Independent, private file-cache directories per series.
- Default OPcache consistency checks.
- Identical effective JIT and memory configuration.
- Equivalent final PHP representation.
- Identical source data.
- One warm-up and ten measured observations per series.
- Independent A and B comparisons.
- Exact output validation after timing.

Define the baseline timing boundary carefully.

The R7 baseline must include the ordinary source-byte read
and decode work required to materialize the block.

The generated-file candidate must include the ordinary
require operation required to materialize the same block.

Do not include unrelated model initialization in only one
side.

Where practical, measure separately:

1. Source binary read.

2. Existing R7 decode from already-read bytes.

3. Complete R7 block materialization.

4. Generated PHP require without a file cache.

5. Generated PHP require during cache fill.

6. Generated PHP require from a filled file cache.

7. Returning or assigning the resulting array.

8. Constructing the relevant projection object.

9. Complete fresh-process wall time.

Use the complete equivalent block-materialization
measurement for the primary block gate.

Keep transport, output hashing and full correctness
validation outside that microbenchmark timer.

Also report end-to-end fresh-process wall times so that
the microbenchmark cannot obscure startup effects.

Record:

- Raw times.
- Median.
- p95.
- Speedup.
- Percentage improvement.
- PHP live memory.
- PHP reserved memory.
- PHP peak memory.
- Incremental memory.
- Process RSS.
- Peak RSS where available.
- Generated file size.
- OPcache artifact size.
- File-cache fill time.
- Generated output hash.
- JIT state before and after representative operations.

The mandatory PHP 8.4.28 block gate is:

    cached_require_median / R7_decode_median <= 0.70

in BOTH paired comparisons.

Use default consistency checks for this decision.

Do not use the result from a configuration with
consistency checks disabled to pass the gate.

Do not average a failed pair with a passing one.

------------------------------------------------------------
B6. Consistency-check diagnostics
------------------------------------------------------------

The Phase 5 specification explicitly requests a diagnostic
of the effect of disabling:

    opcache.file_cache_consistency_checks

Perform this diagnostic separately.

Use only private experimental directories.

Compare:

- Default consistency checks enabled.
- Consistency checks disabled.

Keep other settings identical.

Use fresh processes.

Record whether PHP actually applied the setting.

Report:

- Block loading time.
- Difference in wall time.
- Percentage difference.
- Memory effects.
- Any implications for cache integrity.

This is diagnostic only.

Do not:

- Use disabled consistency checks for scored acceptance.
- Recommend disabling consistency checks to users.
- Make production code rely on disabled checks.
- Change global PHP configuration.

------------------------------------------------------------
B7. PHP 8.5.13 diagnostic
------------------------------------------------------------

Repeat the representative block investigation using
Homebrew PHP 8.5.13.

Use its own independent generated files and OPcache
directories where appropriate.

Never share OPcache binary files across PHP versions.

Verify effective runtime settings separately.

Report:

- PHP 8.5 R7 block decoder timing.
- Generated PHP require timing.
- Cache population timing.
- Default consistency-check timing.
- Disabled consistency-check diagnostic.
- Memory behavior.
- RSS.
- Exact output validation.

Where useful, compare full model load timing on PHP 8.5
against the historical measurement of approximately
89 ms.

Do not treat the historical result as a current
measurement.

Do not let PHP 8.5 performance replace or override the
PHP 8.4.28 gate.

------------------------------------------------------------
B8. Mandatory decision point
------------------------------------------------------------

If either PHP 8.4.28 default-check block comparison fails
the 30% elapsed-time reduction gate:

STOP THE DECODED-WEIGHT IMPLEMENTATION.

Specifically:

- Do not generate PHP files for the remaining weights.
- Do not build a complete generated-weight cache.
- Do not modify ModelLoader.php.
- Do not introduce a cache manager.
- Do not introduce a generation CLI.
- Do not introduce a public cache API.
- Do not change production loading behavior.
- Do not start a different decoded-weight optimization.
- Do not pursue an alternative representation.
- Do not weaken consistency checks.
- Do not relax the threshold.
- Do not substitute PHP 8.5 results.

Retain:

- The single-block generator.
- Diagnostic scripts.
- Exact block verification results.
- Raw measurements.
- Explanations of the observed bottleneck.
- Generated source and artifact metadata.
- Reproduction commands.

Keep large generated files outside the working tree.

Mark the decoded-weight cache implementation INCOMPLETE
or REJECTED AT SCREEN, as appropriate.

Clearly distinguish:

    Investigation completed successfully.

from:

    Optimization qualified for production.

A negative block screen is a valid experimental result.

If the block screen passes in both comparisons with
default checks on PHP 8.4.28, proceed to the conditional
full experiment below.

============================================================
CONDITIONAL EXPERIMENT C:
FULL DECODED-WEIGHT CACHE
============================================================

DO NOT START THIS SECTION UNLESS EXPERIMENT B PASSES.

A successful single-block screen does not automatically
authorize production integration.

It authorizes an isolated complete experimental candidate
subject to all remaining acceptance gates.

------------------------------------------------------------
C1. Design requirements
------------------------------------------------------------

The complete generated cache must:

- Derive exclusively from weights.bin.
- Record the source weights.bin SHA256.
- Preserve the existing model format.
- Preserve the existing converter workflow.
- Preserve the existing R7 decoder.
- Preserve exact R7 projection layout.
- Preserve lazy-loading behavior.
- Preserve all existing public signatures.
- Preserve PHP 8.2+ compatibility.
- Preserve optional pcntl support.
- Preserve pure PHP operation.
- Remain optional.
- Fall back safely when unavailable.
- Require no external dependencies.
- Avoid unconditional startup overhead when disabled.

Generated files must never replace weights.bin.

The original weights.bin remains authoritative.

Do not change:

- Existing model metadata format.
- Existing weight converter.
- Existing model download workflow.
- Existing binary format.
- Existing inference arithmetic.
- Existing projection access ordering.

Do not make generated files a prerequisite for normal
library operation.

The existing model directory must remain usable without
the generated cache.

Do not require write access to the model directory during
ordinary inference.

Do not generate cache files automatically during ordinary
model loading.

Do not silently generate hundreds of megabytes of source
files on the first normal inference request.

Do not require an active OPcache file cache for ordinary
library operation.

------------------------------------------------------------
C2. Cache activation and source matching
------------------------------------------------------------

The generated weight cache may be used ONLY when:

- The supported optional cache has been generated.
- OPcache file caching is genuinely active.
- Required runtime capabilities are available.
- The relevant files are complete.
- The manifest is valid.
- The cache format version is supported.
- Source weights match the recorded SHA256.
- All required representation and compatibility checks
  succeed.
- The cache location satisfies the defined trust model.

In all other cases, use the original R7 decoder.

Investigate the cost of:

- Cache discovery.
- Directory checks.
- Manifest reads.
- PHP version compatibility.
- Model identity checks.
- Weight SHA256 verification.
- Generated-file integrity verification.
- Cache file loading.
- Runtime configuration checks.

Charge all required per-invocation work to the end-to-end
W1 timer.

Do not benchmark with validation disabled and then enable
validation only in production.

Do not precompute a validation result outside the W1
timer and reuse it across fresh processes.

Do not claim exact source matching based solely on:

- Filename.
- File length.
- Modification time.
- Inode.
- User-supplied metadata.

If complete matching requires hashing weights.bin on each
invocation, include that cost in the measured candidate.

Do not weaken cache validation to meet the performance
target.

------------------------------------------------------------
C3. Generated PHP file safety
------------------------------------------------------------

Generated PHP files are executable code.

Treat this as an important design constraint.

Use a private, trusted directory controlled by the same
user as the model and application.

Do not load generated PHP files from:

- Untrusted user input.
- World-writable directories.
- Arbitrary shared temporary directories.
- Network locations.
- Unverified manifests.
- Untrusted paths derived from model metadata.

Do not rely on an untrusted PHP file to return its own
integrity metadata before validating it.

Define and document a clear trust model.

Where practical:

- Use restrictive directory permissions.
- Use deterministic file names.
- Use versioned cache locations.
- Validate manifests before requiring generated files.
- Prevent accidental path traversal.
- Avoid following unexpected symlinks.
- Detect incomplete generation.
- Write generated artifacts atomically.
- Publish a completed cache only after verification.
- Avoid mixed generations.
- Avoid loading partially written PHP files.
- Preserve the previous valid cache if generation fails.

Do not execute corrupted generated PHP files merely to
discover that they are invalid.

If the design cannot simultaneously provide safe,
correct validation and the required performance, reject
the design.

------------------------------------------------------------
C4. Exact numerical correctness
------------------------------------------------------------

Verify EVERY generated value against the original
weights.bin F32 source bytes.

Do not use a sample.

Verify:

- All generated tensors.
- All projection blocks.
- All packed representations.
- All dimensions.
- All array keys.
- All element types.
- Exact element ordering.
- Matrix layout.
- Segment boundaries.
- Original little-endian F32 representations.
- Bias values.
- Relevant model parameters.
- Lazy-loading behavior.

Preserve the concatenated projection SHA256:

db15c65c649638790db8306aebdc865704ee8a2aaf4c1a16a5038aa88c7feabb

Preserve the seven-input SHA256:

3d36015721b1ca675945da63c04312908afdd727f3ea7520a521c1743f783f57

Verify the seven-input output directly against the
accepted working-tree baseline using the existing
serialization method.

Use exact comparisons, not tolerance-based comparisons.

Where relevant verify:

- Embedding lengths.
- Every embedding double.
- Serialized embeddings.
- Binary embedding output.
- Similarity scores.
- Ranking order.
- Duplicate input behavior.
- Normalization behavior.
- Maximum-length inputs.
- Unicode inputs.
- Empty strings.

The accepted Phase 3 real ranking hashes must remain:

Corpus A full ranking:

f88485afa32c127e7314977f3ce9fab8c828f6d77dc4cf173bae65ea22de74bc

Corpus B full ranking:

aa965346bf6d643de7886d893ec85eaddb48554837a4e80654942ca9f327e4cc

Corpus A top 17:

e437526c925437a1176fe1cc2569e74b777ff055c74bf6c9f08a95c409bd2d9c

Use the same Phase 3 query, document contents, document
order and serialization method.

Reuse the Phase 4 real-model verification infrastructure
where practical.

Do not repeat the entire Phase 3 or Phase 4 benchmark
campaign unless a change genuinely affects those paths.

------------------------------------------------------------
C5. Full cache generation measurements
------------------------------------------------------------

Measure:

- Total generator wall time.
- Peak PHP live memory.
- Peak PHP reserved memory.
- Peak RSS.
- Generated PHP source size.
- Generated manifest size.
- Number of generated files.
- OPcache binary size.
- Total disk space.
- Cache population time.
- First-use time.
- Warm-cache load time.
- Cache validation time.
- Weight-file hashing time.
- Incremental cache discovery overhead.
- File counts.
- Largest generated file.
- Number of cache entries.
- Required OPcache memory.
- Behavior near configured limits.

Measure total installation and first-use costs separately
from repeated-process gains.

Calculate:

- Additional disk storage.
- Additional setup time.
- Approximate invocation break-even point.
- Whether the design is operationally practical.

Do not hide generation time or disk usage.

Do not assume generated PHP source is small simply because
weights.bin is approximately 90 MB.

Generate in a memory-bounded fashion.

Avoid keeping multiple complete model representations
alive during generation.

Do not exceed the 1G runtime budget without explicit
authorization.

------------------------------------------------------------
C6. Fair full-cache baseline
------------------------------------------------------------

A decoded-weight cache requires an active OPcache file
cache.

Therefore separate the benefit of caching PHP source from
the incremental benefit of caching decoded weights.

Compare at least:

Configuration 1:

    Current accepted application.
    Original R7 decoder.
    No OPcache file cache.

Configuration 2:

    Current accepted application.
    Original R7 decoder.
    Warm PHP source OPcache file cache.

Configuration 3:

    Candidate application.
    Warm PHP source OPcache file cache.
    Warm decoded-weight cache.
    All production validation enabled.

Configuration 4:

    Candidate application.
    Generated cache unavailable.
    Original R7 decoder fallback.

Keep the source-cache conditions equivalent between
Configurations 2 and 3.

Do not attribute source compilation savings to the
decoded-weight optimization.

The primary incremental decoded-weight comparison is:

    Configuration 2 versus Configuration 3.

Also report:

    Configuration 1 versus Configuration 3.

To retain the decoded-weight implementation require:

- At least 10% W1 elapsed-time reduction against the
  equivalent source-cached R7 baseline in both paired
  comparisons.

- At least 10% W1 elapsed-time reduction against the
  ordinary accepted uncached application in both paired
  comparisons.

- No more than 2% steady inference regression in either
  paired comparison.

- No material regression when the generated cache is
  disabled or unavailable.

Do not obscure a fallback regression by reporting only
the enabled fast path.

If the full design fails any mandatory production gate,
retain the accepted production implementation unchanged
and archive the experimental evidence.

------------------------------------------------------------
C7. Full W1 scored campaign
------------------------------------------------------------

Use the original seven benchmark inputs.

One process per input.

One observation is the sum of seven complete CLI process
wall times.

Include:

- Startup.
- Autoloading.
- OPcache file-cache processing.
- Model discovery.
- Generated-cache discovery.
- Manifest validation.
- Source matching.
- Weight-file hashing.
- Generated-file integrity checks.
- Cache reads.
- Projection construction.
- First inference.
- JIT warm-up.
- Output.
- Shutdown.

Use the predeclared paired methodology.

Run A and B independently.

One warm-up and ten measured observations per side.

Record all raw samples.

Use default OPcache consistency checks.

Report separately:

- Cache fill.
- Warm source cache.
- Warm generated-weight cache.
- Disabled generated cache.
- Invalid generated cache.
- Normal decoder fallback.

Require exact output hashes.

Do not pass the gate using a model-load microbenchmark.

The mandatory target is end-to-end W1.

------------------------------------------------------------
C8. Steady inference and JIT regression
------------------------------------------------------------

Use the unchanged:

    tools/benchmark-inference.php

Verify its protected hash.

Measure steady inference with the accepted baseline and
the complete candidate.

Use paired A/B comparisons.

Use the previously accepted methodology from Round 9
Phases 2–4 where applicable.

One warm-up process followed by ten measured fresh
processes per scored side.

Preserve every internal measurement from the unchanged
benchmark.

Define each process observation as the midpoint median
of its ten measured internal inference iterations.

Report:

- Per-process medians.
- Raw internal samples.
- Series median.
- p95.
- Ratio against baseline.
- Seven-input SHA256.
- Peak PHP memory.
- JIT status.
- Model-load time.

Require:

    candidate_steady / baseline_steady <= 1.02

in BOTH comparisons.

Investigate whether OPcache-backed arrays change:

- Hot trace formation.
- JIT compilation.
- Array guards.
- Array representation.
- Copy-on-write behavior.
- Memory locality.
- Dense kernel execution.
- Projection access.

Confirm that relevant hot traces still compile.

Use isolated diagnostics if needed.

Do not enable expensive JIT debugging during scored
measurements.

Do not revisit dense kernel design.

Do not change arithmetic to compensate for a regression.

------------------------------------------------------------
C9. Resident memory
------------------------------------------------------------

Process RSS is mandatory for the full decoded-weight
experiment.

PHP peak memory may not include OPcache-backed arrays.

Measure separately:

- PHP live allocation.
- PHP reserved allocation.
- PHP peak live allocation.
- PHP peak reserved allocation.
- Resident set size.
- Peak resident set size.
- Private resident memory where available.
- Shared or mapped memory where available.
- OPcache memory utilization.
- Model file mappings where observable.
- File-cache disk usage.

Use existing tooling available on this machine.

Do not install additional monitoring software.

Do not introduce a native dependency.

Inspect memory at comparable lifecycle points:

1. PHP startup.
2. After autoload.
3. After model construction.
4. After accessing projection arrays.
5. After first inference.
6. After steady inference.
7. After repeated inference.
8. After releasing the model where practical.

Do not claim a memory reduction based only on
memory_get_peak_usage().

Do not confuse PHP reserved memory with resident memory.

Do not double-count shared memory.

Investigate whether the generated array causes:

- Unexpected duplication.
- Temporary full-model copies.
- Copy-on-write allocations.
- Retention after model destruction.
- Memory growth across repeated loads.
- Additional file descriptors.
- Unexpected shared-memory pressure.

Preserve existing optional worker behavior.

If the weight representation changes ownership or sharing
characteristics, perform focused worker correctness and
memory diagnostics using the existing Phase 2
infrastructure.

Do not repeat the full Phase 2 campaign unless genuinely
necessary.

------------------------------------------------------------
C10. Automated tests
------------------------------------------------------------

If the full design qualifies for consideration, add
comprehensive automated tests covering:

- Original R7 decoder still works.
- No cache configured.
- CLI OPcache disabled.
- JIT disabled.
- OPcache extension unavailable where testable.
- OPcache status unavailable.
- Restricted OPcache API.
- Disabled opcache_get_status.
- Missing cache directory.
- Missing manifest.
- Invalid manifest.
- Unsupported manifest version.
- Missing generated file.
- Truncated generated file.
- Invalid integrity metadata.
- Stale generated cache.
- Changed weights.bin.
- Changed source weights with identical file size.
- Changed source weights with preserved timestamps.
- Incorrect source checksum.
- Incorrect tensor dimensions.
- Incorrect block representation.
- Incorrect element count.
- Incorrect key ordering.
- Incomplete generation.
- Interrupted generation.
- Cache version mismatch.
- Read-only model directory.
- Read-only existing cache.
- Unavailable cache directory.
- Multiple model directories.
- Multiple model instances.
- Repeated model loads.
- Exact projection contents.
- Exact embeddings.
- Existing lazy-loading behavior.
- Existing exceptions and validation behavior.
- Existing worker behavior.
- Original decoder fallback.
- Existing Phase 3 cache behavior.
- Existing Phase 4 search behavior.

Use isolated temporary model fixtures for mutation tests.

Do not alter the real model.

Keep the normal automated suite practical to run.

Do not require ordinary users to have a populated
generated cache to run the normal tests.

Do not weaken or remove existing tests.

============================================================
GLOBAL CORRECTNESS AND REGRESSION CHECKS
============================================================

Run before the investigation and after any retained
integration:

    composer test
    composer benchmark
    composer accuracy

The accepted Phase 4 working tree previously achieved:

- 119 tests passed.
- 60,354 assertions.
- Two optional skips.
- 25/25 published similarity pairs matching to four
  decimal places.

Verify the actual starting results.

Record any discrepancy.

Run the unchanged:

    tools/benchmark-inference.php

Verify:

- Exact seven-input SHA256.
- Model loading.
- Steady inference.
- JIT availability.
- Peak memory.

Run relevant fallback tests with:

1. CLI OPcache disabled.

       -d opcache.enable_cli=0

2. JIT disabled.

       -d opcache.jit=off

3. Restricted OPcache status.

       -d opcache.restrict_api=/nonmatching-private-path

4. Disabled opcache_get_status.

       -d disable_functions=opcache_get_status

5. No OPcache file-cache directory configured.

6. A configured but unavailable file-cache directory.

Preserve existing behavior when OPcache status cannot be
queried.

Do not make the library depend on opcache_get_status()
being available.

Do not introduce warnings or notices during ordinary
model loading.

Verify that:

- Streaming CLI behavior remains unchanged.
- Worker functionality remains optional.
- Existing cache capacity remains unchanged.
- Phase 3 oversized ranking behavior remains unchanged.
- Phase 4 exact search behavior remains unchanged.
- Binary embedding output remains unchanged.
- Public method signatures remain unchanged.
- Normal model loading does not depend on a persistent
  cache.

Do not repeat the full Phase 4 100,000-vector search
campaign for unrelated source-cache experiments.

============================================================
OUT OF SCOPE
============================================================

Do not change:

- Dense kernel implementations.
- Generated dense kernels.
- Dense kernel generator.
- Matrix arithmetic.
- Attention arithmetic.
- GELU.
- Tokenizer.
- Pooling.
- Layer normalization.
- Dot-product accumulation order.
- Norm accumulation order.
- Normalization arithmetic.
- Existing model format.
- Existing weight converter.
- Existing binary embedding format.
- Existing inference arithmetic.
- Existing worker scheduling.
- Existing worker IPC.
- Existing streaming CLI behavior.
- Existing embedding cache.
- Existing search implementation.
- Existing benchmark-inference.php.
- Existing benchmark-cli.php, unless a genuinely necessary
  correction is separately justified and authorized.
- Existing benchmark-cache.php.
- Existing benchmark-search.php.
- Existing Round 7–9 benchmark artifacts.

Do not introduce:

- Quantization.
- Reduced precision.
- Approximation.
- Alternative inference engines.
- Native extensions.
- FFI.
- Composer dependencies.
- Redis.
- SQLite.
- External caching services.
- Persistent embedding caches.
- Persistent query caches.
- Persistent vector indexes.
- Background daemons.
- Resident inference servers.
- PHP preloading.
- Custom PHP builds.
- System-wide OPcache configuration changes.
- php.ini changes.
- Alternative JIT tuning campaigns.
- Parallel benchmark execution.
- Runtime-generated executable code from untrusted inputs.

Do not revisit previously rejected optimization rounds.

Do not change environment-wide cache settings.

Do not pursue unrelated startup optimizations merely
because this investigation exposes them.

Record interesting future opportunities separately.

============================================================
ACCEPTANCE GATES
============================================================

Report the following gates individually.

GLOBAL GATES

G1. Verified recovery snapshot of the actual working tree.

G2. All protected source and model hashes preserved.

G3. Independent isolated copies and verified source paths.

G4. Correct Herd PHP 8.4.28 runtime for scored runs.

G5. Required JIT and OPcache configuration verified.

G6. Existing automated tests pass.

G7. Accuracy remains unchanged.

G8. Seven-input SHA256 remains exact.

G9. Public API and PHP 8.2+ compatibility preserved.

G10. Existing CLI, worker, cache and exact-search behavior
     preserved.

G11. No production inference arithmetic changes.

G12. Relevant fallback configurations pass.

EXPERIMENT A GATES

A1. Actual source file-cache operation verified.

A2. Cache-fill time and disk usage measured separately.

A3. Identical-code noise controls completed.

A4. Source-cache acceptance criterion declared before
    candidate scoring.

A5. W1 improvement beyond measured noise in comparison A.

A6. W1 improvement beyond measured noise in comparison B.

A7. Exact CLI output equivalence.

A8. JIT remains active.

A9. No material steady inference regression.

A10. No production implementation change required.

Only recommend the source file cache if its applicable
acceptance gates pass.

EXPERIMENT B GATES

B1. Actual largest 387,072-float Round 7 block identified.

B2. Experimental generated representation matches the
    accepted R7 layout.

B3. Every value matches the original F32 source bytes.

B4. Generated PHP file and corresponding OPcache artifact
    verified.

B5. Default consistency checks used for scored runs.

B6. PHP 8.4.28 block elapsed-time ratio <= 0.70 in A.

B7. PHP 8.4.28 block elapsed-time ratio <= 0.70 in B.

B8. Disabled consistency-check diagnostic reported.

B9. PHP 8.5.13 diagnostic reported.

B10. Memory, RSS, generation time and disk usage reported.

B11. No full implementation started before the block
     screen passed.

If B6 or B7 fails, do not proceed to Experiment C.

CONDITIONAL EXPERIMENT C GATES

Only applicable if Experiment B passes.

C1. Generated cache is optional.

C2. Original weights.bin remains authoritative.

C3. Original R7 decoder remains available.

C4. Exact source matching and complete validation.

C5. Safe cache discovery and generation.

C6. Original model format and converter preserved.

C7. Exact concatenated projection SHA256.

C8. Exact seven-input SHA256.

C9. Exact real ranking hashes.

C10. W1 ratio <= 0.90 in comparison A.

C11. W1 ratio <= 0.90 in comparison B.

C12. Incremental decoded-weight benefit isolated from
     source-cache benefit.

C13. Steady inference ratio <= 1.02 in comparison A.

C14. Steady inference ratio <= 1.02 in comparison B.

C15. Hot JIT traces still compile.

C16. No material disabled-cache or fallback regression.

C17. Process resident memory measured and acceptable.

C18. No unbounded retained memory or resource leakage.

C19. Cache generation and fill costs measured.

C20. Generated source and OPcache disk usage measured.

C21. Stale, changed, missing and invalid cache tests pass.

C22. All existing and new automated tests pass.

C23. All relevant fallback configurations pass.

C24. All public API and compatibility requirements
     preserved.

C25. No production code integrated before complete
     acceptance.

Use these verdicts:

    PASS
    INCOMPLETE
    NOT APPLICABLE — BLOCK SCREEN FAILED

Do not mark a failed performance target PASS.

Do not describe an experiment as accepted merely because
its correctness tests passed.

Do not describe a correctly rejected experiment as an
unfinished investigation.

Distinguish experimental completion from production
acceptance.

If a candidate fails mandatory production acceptance,
preserve the existing accepted production implementation
unchanged.

Retain the evidence separately.

============================================================
ARTIFACTS AND DOCUMENTATION
============================================================

Create:

    docs/benchmarks/round9/phase5/

Organize the artifacts clearly, for example:

    phase5/
        README.md
        plan.md
        report.md
        reproduce.md
        handoff/
        runtime/
        controls/
        source-cache/
        block-screen/
        php85/
        full-cache/
        correctness/
        fallback/
        verification/
        scripts/

Only create full-cache artifacts if the block screen
passes.

Save:

- Original Git status.
- HEAD.
- Snapshot location.
- Snapshot manifest.
- Recovery commands.
- Protected hash verification.
- Accepted implementation hashes.
- Baseline source hashes.
- Candidate source hashes.
- Actual loaded source paths.
- Runtime configuration.
- JIT diagnostics.
- OPcache diagnostics.
- Benchmark plan.
- Predeclared thresholds.
- Identical-code timing controls.
- Noise analysis.
- Raw timing samples.
- Cache-fill samples.
- Individual W1 process timings.
- Summed W1 observation timings.
- Median reports.
- p95 reports.
- Throughput.
- Speedups.
- Percentage improvements.
- Regression percentages.
- Output hashes.
- Memory measurements.
- Process RSS measurements.
- File-cache directory inventories.
- Source-cache disk usage.
- Generated source metadata.
- Generated-weight cache metadata.
- Source block selection details.
- Block generation scripts.
- F32 verification reports.
- Projection hash verification.
- PHP 8.5 diagnostics.
- Consistency-check diagnostics.
- Automated test reports.
- Composer benchmark reports.
- Accuracy reports.
- Fallback reports.
- Rejected implementation patches where applicable.
- Final acceptance results.
- Reproduction commands.

Prefer small scripts and deterministic generators over
large generated fixtures.

Do not store:

- Generated full-model PHP source files.
- OPcache binary files.
- Copies of weights.bin.
- Hundreds of megabytes of raw decoded arrays.
- Unnecessary duplicate model artifacts.

Store checksums, sizes, generators and instructions for
recreating large external artifacts.

Provide a report-generation script that can independently
recalculate the results from the retained raw samples.

Ensure that the reporting script:

- Validates expected sample counts.
- Verifies output hashes.
- Identifies warm-ups.
- Checks runtime configuration.
- Computes midpoint medians.
- Computes nearest-rank p95.
- Uses unrounded acceptance comparisons.
- Reports failed gates explicitly.
- Avoids silently dropping records.

Append a separate Round 9 Phase 5 section to:

    OPTIMIZATION_LOG.md

Document:

- Starting baseline.
- Handoff.
- Runtime.
- Investigation.
- Cost attribution.
- Experiment A results.
- Experiment B results.
- Experiment C results, if applicable.
- Rejected ideas.
- Correctness.
- Memory.
- Disk usage.
- Acceptance gates.
- Remaining bottlenecks.
- Reproduction commands.
- Final production decision.

Update README.md only for an optimization that passes
its applicable acceptance gates.

If the source cache wins but the decoded-weight cache
fails, recommend only the source cache.

If neither wins, leave the production implementation and
README recommendations unchanged.

Do not add speculative performance claims.

============================================================
FINAL REPORT
============================================================

At the end, summarize:

1. The verified working-tree baseline and recovery snapshot.

2. Existing CLI startup and model-loading behavior.

3. How much time PHP source loading and compilation cost.

4. How much time weight loading and decoding cost.

5. Whether OPcache actually cached the PHP sources.

6. Source-cache fill time and disk usage.

7. Identical-code noise measurements.

8. Predeclared source-cache acceptance threshold.

9. Source-cache W1 median, p95, absolute milliseconds saved
   and speedup in both paired comparisons.

10. Secondary W2 and bulk workload diagnostics.

11. Whether the source-cache configuration was accepted
    for README recommendation.

12. Exact largest R7 projection-block representation.

13. Generated PHP source size and generation cost.

14. OPcache binary size and cache-fill cost for that block.

15. Exact F32 and R7 representation verification.

16. PHP 8.4.28 block decoder versus cached require
    timings in both comparisons.

17. PHP 8.5.13 block decoder versus cached require timings.

18. Effects of disabling consistency checks, clearly
    labeled diagnostic only.

19. Whether the decoded-weight block passed the mandatory
    30% elapsed-time reduction gate.

20. Whether the full implementation was attempted, and why.

21. Full-cache W1, steady inference, memory, RSS and disk
    results, only if applicable.

22. Exact correctness results and output hashes.

23. Automated test, accuracy and fallback results.

24. Every acceptance gate with its individual verdict.

25. Files changed.

26. Artifact locations.

27. Remaining startup and inference bottlenecks.

28. Whether any production change was accepted.

29. Whether an optional source-cache recommendation was
    added to README.md.

30. The final status of Round 9.

Provide concise summary tables.

Clearly distinguish:

- Source compilation savings.
- Model decoding savings.
- End-to-end startup savings.
- Steady inference performance.
- First-use cache generation cost.
- Repeated-process performance.
- PHP allocation.
- Resident memory.
- Disk storage.

Do not claim an improvement in steady inference based on
a startup-only optimization.

Do not claim that a microbenchmark speedup guarantees an
application-level improvement.

Do not build a full decoded-weight cache if the mandatory
single-block screen fails.

Do not silently ship a partially passing implementation.

Stop after Round 9 Phase 5.

Do not stage or commit anything.
