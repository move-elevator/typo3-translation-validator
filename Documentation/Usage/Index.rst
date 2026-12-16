..  include:: /Includes.rst.txt

..  _usage:

=====
Usage
=====

The extension ships two CLI commands:

..  list-table::
    :header-rows: 1
    :widths: 30 30 40

    * - Page
      - Command
      - Purpose
    * - :ref:`Validation <usage-validate>`
      - ``translations:validate``
      - Validates translation files (mismatches, duplicate keys, schema, encoding,
        placeholders, …) by wrapping ``move-elevator/composer-translation-validator``.
    * - :ref:`Orphan detection <usage-orphans>`
      - ``translations:orphans``
      - Detects orphan (unused) translation keys by diffing XLIFF source keys
        against references collected from Fluid, TCA, PHP, ``Configuration/``,
        TypoScript, FlexForms, JavaScript / JSON and ``domain:key`` strings. Bidirectional check via
        ``--include-missing`` also reports broken references; ``--baseline`` /
        ``--generate-baseline`` freeze an existing backlog for incremental CI
        adoption.

..  toctree::
    :titlesonly:

    Validate
    Orphans
