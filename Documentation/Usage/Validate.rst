..  include:: /Includes.rst.txt

..  _usage-validate:

==========
Validation
==========

:Command:
    ``translations:validate``

Validates translation files of one or more TYPO3 extensions using the
underlying `composer-translation-validator <https://github.com/move-elevator/composer-translation-validator>`__
validators (mismatches, duplicate keys, schema, encoding, placeholders, etc.).

..  figure:: /Images/command-validate.png
    :alt: Example output of translations:validate
    :align: center

    Example output of ``translations:validate``.

..  contents::
    :local:
    :depth: 2


Synopsis
========

..  code-block:: bash

    vendor/bin/typo3 translations:validate [extensions...] [options]

Examples
========

..  code-block:: bash

    # Validate a single extension
    vendor/bin/typo3 translations:validate my_extension

    # Validate several extensions (positional, space-separated)
    vendor/bin/typo3 translations:validate ext_one ext_two ext_three

    # Strict CI mode with GitHub annotations
    vendor/bin/typo3 translations:validate my_extension --fail-on=warning --format=github

    # Validate all extensions of one or more vendors
    vendor/bin/typo3 translations:validate --vendor=move-elevator
    vendor/bin/typo3 translations:validate --vendor=acme,move-elevator

Options
=======

..  confval:: extensions
    :name: validate-extensions

    :type: argument (one or more)
    :Default: none

    Extension keys to validate. Pass one or several space-separated keys, or
    omit when using ``--vendor``. Mutually exclusive with ``--vendor``.

..  confval:: --vendor
    :name: validate-vendor

    :type: string (comma-separated)
    :Default: none

    Discover and validate every extension owned by the given vendor(s). The
    vendor is the first part of the composer name, so packages without a
    composer name are never matched. TYPO3 core (package type
    ``typo3-cms-framework``) is always excluded. Packages without a
    ``Resources/Private/Language`` directory are skipped.
    Mutually exclusive with positional extension keys.

..  confval:: --strict

    :type: flag
    :Default: false

    Treat warnings as errors (alias for ``--fail-on=warning``).

..  confval:: --fail-on
    :name: validate-fail-on

    :type: string (``error`` | ``warning``)
    :Default: ``error``

    Lowest severity that causes a non-zero exit code. Any other value is
    rejected with an error.

..  confval:: --format, -f
    :name: validate-format

    :type: string (``cli`` | ``json`` | ``github``)
    :Default: ``cli``

    Output format. ``github`` emits GitHub Actions annotations.

..  confval:: --only, -o

    :type: string
    :Default: none

    Comma-separated FQCN list — run only the listed validators. See
    :ref:`Validators reference <reference-validators>` for the available
    fully-qualified class names. Entries that are not validators are dropped
    with an error. A list without any valid entry fails the extension.

..  confval:: --skip, -s

    :type: string
    :Default: none

    Comma-separated FQCN list — skip the listed validators. See
    :ref:`Validators reference <reference-validators>` for the available
    fully-qualified class names. Invalid entries are handled as for
    ``--only``.

..  confval:: --exclude, -e

    :type: string
    :Default: none

    Comma-separated glob patterns — exclude matching files from the validation
    run (e.g. ``"**/backup/**,**/*.bak"``). Can also be set per extension via
    the ``validate.exclude`` key in ``Configuration/TranslationValidator.yaml``; the
    CLI flag overrides the YAML list.

..  confval:: --recursive, -r

    :type: flag
    :Default: false

    Search recursively in the language directory.


Validators
==========

..  seealso::

    The :ref:`Validators reference <reference-validators>` page lists all 11
    shipped checks (9 run by default, 2 are opt-in) with one-line descriptions and deep-links into the upstream
    ``composer-translation-validator`` documentation.

Quick reminder: validators live in the
``MoveElevator\ComposerTranslationValidator\Validator\`` namespace. Pass the
fully-qualified class name to ``--only`` / ``--skip``.

Configure validator-specific settings via the per-extension config file —
see :ref:`Configuration <configuration>` for the YAML schema and the
:ref:`Validators reference <reference-validators>` for the per-validator
options that the upstream library exposes.


Exit codes
==========

==== =======================
Code Meaning
==== =======================
0    no findings at or above the ``--fail-on`` threshold. With the default
     ``--fail-on=error`` warnings still give ``0``. The same applies when an
     extension has no translation files (warning in the ``cli`` format only)
     or ``--vendor`` matches nothing (warning in every format)
1    one or more findings at or above ``--fail-on`` threshold, or the run
     could not start (invalid option, unknown extension, broken configuration)
==== =======================
