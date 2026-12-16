..  include:: /Includes.rst.txt

..  _usage-orphans:

================
Orphan detection
================

:Command:
    ``translations:orphans``

Detects orphan (unused) translation keys in one or more TYPO3 extensions by
comparing the keys defined in source-language XLIFF files against references
collected from the extension's Fluid templates, TCA configuration, PHP source,
the remaining ``Configuration/`` files, TypoScript / TSconfig, FlexForm data
structures, ``Resources/Public/`` JavaScript / JSON and TYPO3 v14
``domain:key`` strings outside Fluid.

A key is reported as orphan when it appears in an XLIFF source file but never
shows up in any registered scanner's output.

The XLIFF source-file discovery follows the conventions documented in the
`TYPO3 XLIFF format reference
<https://docs.typo3.org/m/typo3/reference-coreapi/main/en-us/ApiOverview/Localization/XliffFormat.html>`__
— every ``*.xlf`` or ``*.xliff`` file below ``Resources/Private/Language/`` (subdirectories
included) and the ``labels.xlf`` of a ``Configuration/Sets/<Name>/`` site set
is treated as a source file; filenames prefixed with a BCP-47 language tag (``de.locallang.xlf``,
``de-CH.locallang.xlf``, ``pt-br.locallang.xlf``, ``zh-Hant.locallang.xlf``,
etc.) are treated as translation variants and skipped, because they inherit
the source key set.

..  figure:: /Images/command-orphan.png
    :alt: Example output of translations:orphans
    :align: center

    Example output of ``translations:orphans`` with ``--include-missing``.

..  seealso::

    *   :ref:`Missing references <reference-missing-references>` — the
        ``--include-missing`` companion check
    *   :ref:`Scanners <reference-scanners>` — what each scanner sees as a
        reference
    *   :ref:`Limitations <reference-limitations>` — known gaps and how to
        suppress false positives

..  contents::
    :local:
    :depth: 2


Synopsis
========

..  code-block:: bash

    vendor/bin/typo3 translations:orphans [extensions...] [options]


Examples
========

..  code-block:: bash

    # Scan a single extension
    vendor/bin/typo3 translations:orphans my_extension

    # Scan several extensions (positional, space-separated)
    vendor/bin/typo3 translations:orphans ext_one ext_two ext_three

    # Scan all extensions of one or more vendors
    vendor/bin/typo3 translations:orphans --vendor=move-elevator
    vendor/bin/typo3 translations:orphans --vendor=acme,move-elevator

    # CI-mode: fail when an orphan without any trace is found
    vendor/bin/typo3 translations:orphans my_extension --fail-on=orphan

    # Strict: also fail on "possibly unused" orphans (string literal or
    # dynamic-key hint)
    vendor/bin/typo3 translations:orphans my_extension --fail-on=orphan,orphan-uncertain

    # Bidirectional check: also report references that point at keys which
    # are not defined in any XLIFF source file.
    vendor/bin/typo3 translations:orphans my_extension --include-missing

    # CI-mode: fail when any missing reference is found (implies --include-missing)
    vendor/bin/typo3 translations:orphans my_extension --fail-on=missing

    # Fail on every finding kind in one run
    vendor/bin/typo3 translations:orphans my_extension --fail-on=orphan,missing
    vendor/bin/typo3 translations:orphans my_extension --fail-on=any    # orphan,orphan-uncertain,missing

    # Machine-readable JSON for custom tooling
    vendor/bin/typo3 translations:orphans my_extension --include-missing --format=json

    # GitHub Actions annotations (inline diff comments on PRs)
    vendor/bin/typo3 translations:orphans my_extension --include-missing --format=github

    # Freeze the current findings as an accepted baseline (CI ratchet)
    vendor/bin/typo3 translations:orphans my_extension --generate-baseline

    # Fail only on findings introduced after the baseline was taken
    vendor/bin/typo3 translations:orphans my_extension --baseline --fail-on=any


Options
=======

..  confval:: extensions

    :type: argument (one or more)
    :Default: none

    Extension keys to scan. Pass one or several space-separated keys, or
    omit when using ``--vendor``. Mutually exclusive with ``--vendor``.

    Scanning several extensions in **one** run is not the same as running the
    command once per extension: see :ref:`usage-orphans-cross-extension`.

..  confval:: --vendor

    :type: string (comma-separated)
    :Default: none

    Discover and scan every extension owned by the given vendor(s), matched
    against the vendor part of the composer name. TYPO3 core is always
    excluded. Mutually exclusive with positional extension keys. Scans them
    as one run, so cross-extension references count: see
    :ref:`usage-orphans-cross-extension`. Packages without a
    ``Resources/Private/Language`` directory are skipped. When nothing
    matches, the command warns and exits ``0``.

..  confval:: --include-missing

    :type: flag
    :Default: false

    Also report :ref:`missing references <reference-missing-references>` —
    keys referenced in any scanned source (Fluid, TCA, PHP,
    ``Configuration/``, TypoScript, FlexForms, JavaScript / JSON and
    ``domain:key`` strings) that do not exist in any XLIFF source file of the
    same extension.

..  confval:: --format, -f

    :type: string (``cli`` | ``json`` | ``github``)
    :Default: ``cli``

    Output format:

    *   ``cli`` — grouped human-readable output (default)
    *   ``json`` — single JSON document with ``{"extensions": [...]}`` shape;
        ideal for piping into custom tooling
    *   ``github`` — emits one ``::warning`` per finding for inline display on
        pull-request diffs in GitHub Actions. Orphan annotations point at the
        source file (``file=``), missing-reference annotations carry
        ``file=`` and ``line=``.
        Paths are written relative to the process working directory (e.g.
        ``packages/my_extension/Resources/…``), because that is what GitHub
        resolves annotations against — run the command from the repository
        root.

    ``json`` and ``github`` emit nothing but the payload: the banner and
    section headings of the ``cli`` format are suppressed. Findings are sorted,
    so repeated runs of the same code produce the same findings in the same order
    (the ``stats.durationMs`` field of ``json`` differs between runs).

    Mirrors the ``--format`` flag of :ref:`translations:validate
    <usage-validate>`.

..  confval:: --fail-on

    :type: string (``orphan`` | ``orphan-uncertain`` | ``missing`` | ``any`` | comma-separated combination)
    :Default: none

    Comma-separated finding kinds that should cause a non-zero exit. Without
    this option the command always exits 0. Including ``missing`` implicitly
    enables ``--include-missing``.

    Examples:

    *   ``--fail-on=orphan`` — fail when at least one orphan **without any
        trace** is found. Orphans whose bare key also appears as a PHP string
        literal, or that match a dynamic-key construction, are listed as
        *possibly unused* and do not fail this gate
    *   ``--fail-on=orphan-uncertain`` — fail when at least one *possibly
        unused* orphan is found
    *   ``--fail-on=missing`` — fail on any missing reference (implies
        ``--include-missing``)
    *   ``--fail-on=orphan,missing`` — fail on either finding kind
    *   ``--fail-on=any`` — alias for ``orphan,orphan-uncertain,missing``

..  confval:: --baseline

    :type: flag
    :Default: false

    Ignore findings recorded in the baseline file and fail only on findings
    introduced afterwards. Combine with ``--fail-on`` to gate CI on new
    findings only. Errors out when the baseline file does not exist — run
    ``--generate-baseline`` first. See :ref:`Baseline <usage-orphans-baseline>`.

..  confval:: --generate-baseline

    :type: flag
    :Default: false

    Write the current findings to the baseline file and exit ``0`` (does not
    gate on ``--fail-on``, but an invalid ``--fail-on`` value is still
    rejected). Re-run after intentionally accepting the remaining debt or
    to prune stale entries. Honours ``--include-missing``: missing references
    are only snapshotted when that flag (or ``--fail-on=missing``) is set.

..  confval:: --baseline-file

    :type: string (path)
    :Default: ``<ext>/Configuration/TranslationValidator.baseline.json`` (or :confval:`orphans.baseline`)

    Override the baseline file path used by ``--baseline`` and
    ``--generate-baseline``. Rejected when more than one extension is scanned
    (several extension keys, or a ``--vendor`` that matches several): a single file cannot hold several extensions'
    baselines, and ``--generate-baseline`` would overwrite it once per
    extension, leaving only the last one's findings. Rely on the per-extension
    default in that case.


..  _usage-orphans-cross-extension:

Scanning several extensions at once
===================================

A key is reported as an orphan when *no scanned extension* references it —
not merely when its own extension does not. Library-style extensions that
define labels for their dependents rely on this: scanned on its own, every
such key looks unused.

..  code-block:: bash

    # `ext_a`'s shared labels are used from `ext_b` — false orphans
    vendor/bin/typo3 translations:orphans ext_a

    # both are scanned in one run, so the references from `ext_b` count
    vendor/bin/typo3 translations:orphans ext_a ext_b
    vendor/bin/typo3 translations:orphans --vendor=acme

Two consequences worth knowing:

*   Splitting one run into several invocations (one job per extension in a CI
    matrix, say) reintroduces the false positives. Keep the extensions that
    reference each other in the same invocation.
*   References from an extension that is *not* part of the run stay invisible.
    A key used only by a third-party extension outside your vendor scope needs
    :confval:`orphans.suppressions` or the
    :ref:`baseline <usage-orphans-baseline>`.

Missing-reference detection is unaffected and stays per extension: it only
considers references to the extension being scanned, and reports file paths
relative to that extension's root.


Output
======

Orphan findings are grouped by the XLIFF source file in which each unused
key lives:

..  code-block:: text

    Extension: my_extension
    -----------------------

    Resources/Private/Language/locallang.xlf (4 orphans)
        - welcome.title
        - welcome.subtitle
        - button.save
        - button.cancel

    Resources/Private/Language/locallang_db.xlf (1 orphan)
        - field.removed

     [WARNING] Found 5 orphan key(s) across 2 XLIFF file(s) — 12 defined, 7 referenced.

A clean run ends with ``Clean (12 defined, 7 referenced).``

An orphan that is possibly still in use carries a hint line. The summary then
adds how many of the reported keys carry one:

..  code-block:: text

    Resources/Private/Language/locallang.xlf (2 orphans)
        - orphan.history.record.set
          ↳ possibly referenced dynamically: Classes/Utility/DiffUtility.php:28 (suggested suppression: orphan.history.record.*)
        - event.message.ok
          ↳ possibly unused: the key also appears as a string literal at Classes/Demo.php:12

     [WARNING] Found 2 orphan key(s) across 1 XLIFF file(s) — 12 defined, 7 referenced.

    1 of them only appear as a string literal or dynamic key (possibly unused, listed with a hint). The other 1 have no trace.

With ``--include-missing``, :ref:`missing references <reference-missing-references>`
follow, grouped by the source file that contains them:

..  code-block:: text

    Resources/Private/Templates/Demo.html (1 missing reference)
        - line 13: referenced.fluid.subtitle

     [WARNING] Found 1 missing reference(s) across 1 occurrence(s) in 1 source file(s).


..  _usage-orphans-baseline:

Baseline
========

For existing extensions with a backlog of findings, freeze the current state
into a **baseline** and let CI fail only on *new* findings. This is the ratchet
pattern known from PHPStan / Psalm.

..  code-block:: bash

    # 1. Snapshot the current findings (commit the generated file)
    vendor/bin/typo3 translations:orphans my_extension --generate-baseline

    # 2. From now on, CI only fails on findings added after the snapshot
    vendor/bin/typo3 translations:orphans my_extension --baseline --fail-on=any

The baseline is stored per extension as JSON (default location
``Configuration/TranslationValidator.baseline.json``, override via
:confval:`orphans.baseline` or :confval:`--baseline-file`) and is meant to be
committed to version control. Entries are human-readable and sorted for clean
diffs:

..  code-block:: json

    {
        "generatedAt": "2026-06-23",
        "orphans": [
            "LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:legacy.label"
        ],
        "missingReferences": [
            { "key": "LLL:EXT:my_extension/Resources/Private/Language/locallang.xlf:typo.key", "file": "Classes/Controller/FooController.php" }
        ]
    }

Identity is deliberately line-independent: orphans are tracked by their full
LLL key, missing references by key **and source file** (not line number), so
unrelated edits do not invalidate baselined entries.

When a baselined finding is later fixed, its entry becomes **stale**. The CLI
output reports the stale count (it never fails the build) — re-run
``--generate-baseline`` to prune them. A baseline that was generated with
``--include-missing`` and is applied without it reports all its missing
references as stale, because that run does not collect any. Use the same flags
for both.

Adding a new scanner moves keys from *orphan* to *used*, so a baseline can only
gain stale entries to prune. A scanner can also surface new references to keys
that do not exist, so an upgrade may report new *missing* references that the
baseline does not cover.


Exit codes
==========

**0** — clean run, findings without a matching ``--fail-on`` flag, a
successful ``--generate-baseline`` run, or ``--vendor`` matching no extension
(with a warning).

**1** — any of the following:

*   ``--fail-on`` includes ``orphan`` and at least one orphan without any trace was found
*   ``--fail-on`` includes ``orphan-uncertain`` and at least one possibly unused orphan was found
*   ``--fail-on`` includes ``missing`` and at least one missing reference was found
*   ``--baseline`` was used without an existing baseline file, or the file is
    not valid JSON
*   the baseline file could not be written, or ``orphans.baseline`` points
    outside the extension
*   an unknown extension / invalid argument was passed
