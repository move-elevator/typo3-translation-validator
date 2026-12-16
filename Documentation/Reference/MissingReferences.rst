..  include:: /Includes.rst.txt

..  _reference-missing-references:

==================
Missing references
==================

:Used by:
    :ref:`translations:orphans <usage-orphans>` (via ``--include-missing``)

By default the orphan detector reports keys that are *defined but never
referenced* — the **orphans**. With ``--include-missing`` it also reports the
reverse direction: keys that are *referenced but never defined* in any XLIFF
source file of the same extension. These are the **missing references**.

What this catches
=================

* Typos in ``<f:translate key="…" />`` calls — TYPO3 silently falls back to
  rendering the literal key string at runtime, so the mistake is easy to miss
  in development.
* References to keys that were renamed or deleted from the XLIFF source.
* Implicit-mode ``<f:translate key="foo" />`` resolving against
  ``locallang.xlf`` while the actual key lives in ``locallang_db.xlf`` or
  another variant — TYPO3's runtime would fail the lookup, so the report is
  correct.

Cross-extension references (``LLL:EXT:other_ext/…``) are intentionally
**filtered out** — their XLIFF sources are outside the current extension's
scope and would otherwise flood the report with false positives.

References with a fallback
==========================

A Fluid ``f:translate`` that carries an explicit ``default`` argument is
**not** reported as a missing reference, even when the key is undefined:

..  code-block:: html

    <!-- Not reported: the default makes the key optional -->
    <f:format.nl2br>{f:translate(key: 'mail.signature', default: '')}</f:format.nl2br>

The reasoning is that such a call cannot fail at runtime — TYPO3 renders the
``default`` value when the key is absent — so the undefined key is intentional
(an integrator-overridable label) rather than a mistake. This applies to any
``default`` value, including an empty string. If the *same* key is also
referenced elsewhere *without* a default, that other occurrence is still
reported. Text inside the tag counts as a default too
(``<f:translate key="x">List</f:translate>``), and ``translate`` ViewHelpers of
another namespace than ``f`` are never reported, as their resolution rules are
unknown. The same applies to the JavaScript equivalent — a
``TYPO3.lang['key']`` access followed by a ``||`` or ``??`` fallback.

Other references that are not reported
======================================

Besides cross-extension references and references with a fallback, a key is
**not** reported as missing when:

* it matches a pattern of :confval:`orphans.suppressions` (key glob)
* the file containing the reference matches a pattern of
  :confval:`orphans.ignorePaths` (path glob). The reference still counts for
  orphan detection
* it comes from a template under
  ``Resources/Private/{Templates,Partials,Layouts}/<Name>/`` whose directory
  name is multi-word PascalCase (``IndexedSearch``). Such a template is
  commonly an override for another extension, which resolves bare keys against
  its own extension. Single-word directories (``Form``, ``Mail``) and a
  directory that matches the scanned extension's own key are still checked
* it is a ``labels`` reference of a backend module in
  ``Configuration/Backend/Modules.php``, which expands to keys a module needs
  only partly

When to enable
==============

Use ``--include-missing`` interactively during development to surface broken
references with file and line numbers. In CI, use ``--fail-on=missing`` (or
``--fail-on=any``) to gate merges — that implicitly enables
``--include-missing``.

Output
======

Each finding is grouped by the source file containing the reference, with the
exact line number of the offending call:

..  code-block:: text

    Extension: my_extension
    -----------------------

    Resources/Private/Templates/Demo.html (1 missing reference)
        - line 12: welcom.title

    Classes/Service/Demo.php (1 missing reference)
        - line 34: typo

     [WARNING] Found 2 missing reference(s) across 2 occurrence(s) in 2 source file(s).

The :ref:`Scanners <reference-scanners>` page documents which call patterns
each scanner recognises as a reference.
