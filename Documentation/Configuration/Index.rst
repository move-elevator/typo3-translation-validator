..  include:: /Includes.rst.txt

..  _configuration:

=============
Configuration
=============

Per-extension configuration
===========================

Place a ``Configuration/TranslationValidator.yaml`` file inside the extension
you want to scan. Settings declared there override the built-in defaults
for that extension only. The file is **optional** — without it the defaults
apply. A file larger than 64 KB or one that is not valid YAML is ignored as a
whole, and the defaults apply as if it did not exist. Entries of a list
setting that are not non-empty strings are dropped.

Top-level keys group settings by the command they affect:

*   ``validate:`` — settings consumed by :ref:`translations:validate
    <usage-validate>`
*   ``orphans:`` — settings consumed by :ref:`translations:orphans
    <usage-orphans>`

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/TranslationValidator.yaml

    validate:
      # Default validator selection (CLI --only / --skip override these)
      only:
        - MoveElevator\ComposerTranslationValidator\Validator\MismatchValidator
        - MoveElevator\ComposerTranslationValidator\Validator\DuplicateKeysValidator
      skip:
        - MoveElevator\ComposerTranslationValidator\Validator\HtmlTagValidator

      # File-path globs to exclude from validation (CLI --exclude overrides)
      exclude:
        - "**/backup/**"
        - "**/*.bak"

      # Validator-specific options
      validators:
        KeyCountValidator:
          threshold: 500
        KeyNamingConventionValidator:
          convention: camelCase

    orphans:
      # Key-glob suppression list for orphan / missing-reference detection
      suppressions:
        - 'form.error.*'
        - 'plugin.tx_myext.flexform.*'
        - 'LLL:EXT:my_extension/Resources/Private/Language/locallang_dynamic.xlf:*'

      # Reference-source-path globs whose missing-reference findings are dropped
      ignorePaths:
        - 'Configuration/TCA/**'
        - 'Resources/Private/Templates/Generated/*'

      # Custom translation helper methods recognised by PhpScanner / ConfigurationScanner
      translationHelperMethods:
        - translate            # private function translate(string $key, ...): string
        - getLll               # static TranslateUtility::getLll(string $key)

      # Path to the committed baseline file (relative to the extension root)
      baseline: Configuration/TranslationValidator.baseline.json


Validate settings
=================

Settings consumed by :ref:`translations:validate <usage-validate>`. All
options live under the top-level ``validate:`` key.

..  confval:: validate.only

    :type: list of strings (FQCNs)
    :Default: ``[]`` (run all available validators)

    Default ``--only`` value for ``translations:validate`` on this extension.
    Each entry is the fully-qualified class name of a validator (e.g.
    ``MoveElevator\ComposerTranslationValidator\Validator\MismatchValidator``).
    The CLI flag overrides this list when supplied. Entries that are not
    validators are dropped with an error, and a list without any valid entry
    fails the extension.

..  confval:: validate.skip

    :type: list of strings (FQCNs)
    :Default: ``[]`` (run all available validators)

    Default ``--skip`` value for ``translations:validate``. Same FQCN format
    as ``only``, including the handling of invalid entries. The CLI flag
    overrides this list when supplied.

..  confval:: validate.exclude

    :type: list of strings (glob patterns)
    :Default: ``[]``

    File-path globs that ``translations:validate`` skips during XLIFF file
    collection (e.g. ``**/backup/**``, ``**/*.bak``). Useful when an extension
    ships template / reference XLIFFs that should not count as live
    translations. The CLI flag ``--exclude`` overrides this list when
    supplied.

..  confval:: validate.validators

    :type: array

    Map of validator class basename to validator-specific options. Keys
    correspond to the ``setValidatorSettings()`` interface of the underlying
    composer-translation-validator library — see its
    `validator reference <https://move-elevator.github.io/composer-translation-validator/reference/validators.html>`__
    for the full list of per-validator options.

    The upstream
    `configuration file reference
    <https://move-elevator.github.io/composer-translation-validator/configuration/config-file.html>`__
    lists every supported key, but ``typo3_translation_validator`` honours
    only the subset shown above. Upstream keys like ``paths``, ``format`` and
    ``recursive`` are derived from the TYPO3 extension context or CLI flags
    instead.


Orphan detection settings
=========================

Settings consumed by :ref:`translations:orphans <usage-orphans>`. All options
live under the top-level ``orphans:`` key.

..  confval:: orphans.suppressions

    :type: list of strings (glob patterns)
    :Default: ``[]``

    Glob patterns that exclude matching **keys** from orphan and
    missing-reference detection. Patterns are evaluated against both the bare
    key (``form.error.required``) and the full LLL path
    (``LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:form.error.required``),
    so the shorter form is usually enough.

    Glob syntax follows :php:`fnmatch()`:

    *   ``*`` — matches any sequence of characters (including dots and ``/``)
    *   ``?`` — matches a single character
    *   ``[abc]`` / ``[!abc]`` — character class, negated character class
    *   ``\`` — escapes the next character

    Patterns are **anchored** — a pattern like ``form`` does not match
    ``form.error.required``. Use ``form.*`` or ``form*`` instead.

    Typical use cases:

    *   Dynamically constructed keys: ``'form.error.*'`` for
        ``LocalizationUtility::translate('form.error.' . $code, ...)``
    *   Database-backed key namespaces: ``'plugin.tx_myext.flexform.*'``
    *   Whole-file suppressions:
        ``'LLL:EXT:my_ext/.../locallang_dynamic.xlf:*'``

..  confval:: orphans.ignorePaths

    :type: list of strings (glob patterns)
    :Default: ``[]``

    Glob patterns matched against the **relative file path** of each
    reference occurrence in the missing-reference report. Matching paths are
    dropped from the report.

    Their references still count for orphan detection, so keys referenced
    only from ignored paths are not falsely flagged as orphans.

    Glob syntax follows :php:`fnmatch()` without ``FNM_PATHNAME``, so ``*``
    already matches across ``/``. The conventional ``**`` is accepted as a
    synonym for users coming from ``.gitignore`` / ``ripgrep``.

    Typical use cases:

    *   Silence the noisy ``$ll . '…'`` legacy TCA pattern in code that is
        being progressively migrated: ``'Configuration/TCA/**'``
    *   Suppress findings from auto-generated templates that reference keys
        via mechanisms the scanner cannot trace:
        ``'Resources/Private/Templates/Generated/*'``
    *   Exclude a vendored sub-tree: ``'Vendor/Library/**'``

    Unlike :confval:`orphans.suppressions`, this targets the **source
    location** of references rather than the LLL key itself — useful when the
    same key is referenced from both clean and noisy paths.

..  confval:: orphans.translationHelperMethods

    :type: list of strings (method names)
    :Default: ``[]``

    Method names that the PHP AST scanner and the ConfigurationScanner treat
    as translation helpers. For each registered name, calls of the form
    ``$x->methodName('key.path', ...)`` (instance) or
    ``SomeClass::methodName('key.path', ...)`` (static) are emitted as
    references to
    ``LLL:EXT:<currentExtension>/Resources/Private/Language/locallang.xlf:key.path``.

    This closes the gap when an extension hides translation lookups behind a
    custom helper instead of using ``LocalizationUtility::translate`` /
    ``LanguageService::sL`` directly — for example:

    ..  code-block:: php

        // Recognised when 'translate' is registered:
        $this->translate('header.greeting', 'Hello');

        // Recognised when 'getLll' is registered:
        TranslateUtility::getLll('widget.contentPlanner.title');

    Only the **first** string argument is interpreted as a key; dynamic
    expressions (``$this->translate('prefix.' . $code)``) are skipped, same
    as for the built-in handlers.

..  confval:: orphans.baseline

    :type: string (path)
    :Default: ``Configuration/TranslationValidator.baseline.json``

    Path (relative to the extension root) of the baseline file used by the
    ``--baseline`` / ``--generate-baseline`` flags of
    :ref:`translations:orphans <usage-orphans>`. The CLI flag
    :confval:`--baseline-file` overrides this value. See the
    :ref:`baseline workflow <usage-orphans-baseline>` for the ratchet pattern
    and file format.

    The path must stay inside the extension. Absolute paths, ``..`` segments
    and paths escaping through a symlinked directory are rejected with an
    error. The same applies to dangling symlinks and parent directories that
    cannot be resolved. The reason is that this file belongs to the *scanned*
    extension — under ``--vendor`` that is every third-party package in the
    installation, and a package must not be able to direct
    ``--generate-baseline`` at an arbitrary location.


Filter mechanisms at a glance
=============================

Four settings filter findings out of the report. They target different axes
and apply to different commands — picking the right one matters:

..  list-table::
    :header-rows: 1
    :widths: 22 18 30 30

    * - Setting
      - Command
      - Filters by
      - Stage
    * - :confval:`orphans.suppressions`
      - ``translations:orphans``
      - Translation **key** (glob)
      - After detection
    * - :confval:`orphans.ignorePaths`
      - ``translations:orphans`` (``--include-missing`` only)
      - Reference **source path** (glob)
      - Report filter — keys still count for orphan detection
    * - :confval:`orphans.baseline`
      - ``translations:orphans`` (``--baseline`` only)
      - Previously **accepted findings** (snapshot). The setting only names the
        baseline file, the filtering is switched on by ``--baseline``
      - Report filter — only findings added after the snapshot remain
    * - :confval:`validate.exclude`
      - ``translations:validate``
      - XLIFF **file path** (glob)
      - Pre-collection — files are never parsed


Custom scanners
===============

For cases where glob suppressions or YAML settings are not enough — for
example emitting synthetic references derived from database values — write a
class implementing
``MoveElevator\Typo3TranslationValidator\Scanner\ScannerInterface`` and
register it with the ``typo3_translation_validator.scanner`` DI tag in your
project's ``Configuration/Services.yaml``. The ``CompositeScanner`` picks it
up automatically and merges its findings with the bundled scanners. No
additional PSR-14 event surface is provided — custom scanners cover the same
extension points with less API churn.
