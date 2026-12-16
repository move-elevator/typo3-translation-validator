..  include:: /Includes.rst.txt

..  _reference-limitations:

===========
Limitations
===========

:Applies to:
    :ref:`translations:orphans <usage-orphans>` (orphan and missing-reference
    detection)

The detector is intentionally conservative — false positives (a real key
flagged as orphan) are weighted more heavily than false negatives. The table
below lists known gaps and the recommended workaround.

..  list-table::
    :header-rows: 1
    :widths: 40 60

    * - Limitation
      - Resolution
    * - Custom scanners or runtime-injected references
      - Implement
        ``MoveElevator\Typo3TranslationValidator\Scanner\ScannerInterface``
        and register the class with the
        ``typo3_translation_validator.scanner`` DI tag. Custom scanners can
        emit synthetic references (e.g. derived from database values) and
        join the :ref:`bundled scanners <reference-scanners>` pipeline.
    * - Bare keys resolve against the default ``locallang.xlf``
      - Bare (non-``LLL:EXT:``) keys in Fluid (``<f:translate key="x" />``) are
        resolved against the scanned extension's default
        ``Resources/Private/Language/locallang.xlf`` by convention. A key that
        actually lives in another file (e.g. ``locallang_be.xlf``) or is
        registered at runtime from a different extension can therefore show up
        as a false orphan or false missing reference. Use
        ``orphans.suppressions`` to silence such keys, or set ``extensionName``
        / a full ``LLL:EXT:`` path at the call site. Bare JavaScript keys
        (``TYPO3.lang['x']``) point at every label file that defines them
        instead.
    * - Keys assembled at runtime from fragments
      - The scanners reconstruct keys built from **statically resolvable**
        fragments — file-scope variables, class constants and properties
        are followed across files when the surrounding parts are literals:

        *   ``Answer::TABLE_NAME . '.value_type.0'`` (class constant in TCA)
        *   ``self::LLPATH . 'name'`` (``self::``/``static::`` constant of the enclosing class)
        *   ``self::$LLL . 'name'`` (static-property prefix + literal suffix)
        *   ``$this->localLangPrefix . 'name'`` (instance property with a literal default)
        *   ``$ll = 'LLL:EXT:…:'; … $ll . 'tx_demo'`` (file-scope variable)

        A fragment that only exists at **runtime** still cannot be resolved and
        its target shows up as a false orphan:

        *   dynamic suffix —
            ``translate('validationerror_validation.' . $field->getValidation())``
        *   helper methods that prepend a fixed prefix *and* use a non-default
            language file — ``$this->getLabel('formnote.noform')`` resolving to
            ``…/locallang_db.xlf:flexform.main.formnote.noform``

        Silence the affected keys with ``orphans.suppressions`` (glob patterns
        such as ``validationerror_validation.*`` or
        ``flexform.main.formnote.*``), or emit synthetic references from a
        custom scanner when the fragments can be enumerated statically.

        The static part counts as a prefix whatever its last character
        (``'LLL:EXT:…:status_' . $status``), in ``translate()`` and configured
        helper calls (``'validation.' . $type``), in interpolated strings
        (``"type.$type"``) and before a ``%`` placeholder
        (``sprintf('LLL:EXT:…:kind.%s', $kind)``). A complete key followed by a
        runtime operand (``'LLL:EXT:…:title' . PHP_EOL``) is read the same way,
        so it is no longer checked as a reference.

        When such a dynamic construction (PHP, TCA or YAML concatenation, a
        ``translate()`` or helper call, or a Fluid ``{variable}``-interpolated
        key) shares its static prefix with a reported orphan, the orphan report annotates it with the construction
        site and a ready-to-use suppression pattern — no need to grep the
        source manually. This is a best-effort hint, not a suppression: the
        orphan is still reported, but as *possibly unused* (see below). It is
        not available for JavaScript
        (``TYPO3.lang['prefix.' + var]``), which is not detected at all yet.
    * - Class constants and properties are read from their declaration only
      - The values behind ``self::LLPATH``, ``Foo::TABLE`` or
        ``self::$LLL`` come from an index of the extension's ``Classes/`` and
        ``Configuration/`` PHP files, built from the token stream. A value
        counts only when it is one whole quoted string literal, so
        ``const A = 'a' . 'b';``, a heredoc or nowdoc value, a parenthesised
        literal (``const A = ('a');``) and a literal ended by a closing tag
        (``?>``) are not resolved. A property default can be overwritten by a
        subclass or constructor, the index only knows the declaration. The
        index is keyed by the short class name, so when two classes of that
        name exist the last one read wins. A syntax error does not stop the
        index, the whole file is read as tokens, but badly unbalanced braces can
        hide the members after them. The affected keys show up
        as dynamic or unresolved, silence them with
        ``orphans.suppressions`` or move the value into a plain string constant.
    * - PHP files that do not parse are skipped
      - A PHP file with a syntax error yields no references. PhpScanner logs
        it as a notice, and so does ConfigurationScanner when
        ``translationHelperMethods`` is configured. TcaScanner and
        ConfigurationScanner without helper methods skip it silently.
        Fix the file or run the scan on a branch that parses.
    * - Keys that only appear as a plain string literal
      - A key can travel as a literal before it reaches a translation call
        (``$messageKey = 'event.message.ok'``, a ``'label' => 'tx_mask.max'``
        config array, ``$this->addError('validationErrorRequired')``). No
        scanner resolves that, so the orphan detector looks for PHP string
        literals in ``Classes/``, ``Configuration/`` and ``ext_*.php`` that
        equal the bare key of a reported orphan. Such an orphan stays in the
        report but is marked *possibly unused*, like an orphan with a dynamic-key
        hint. Plain ``--fail-on=orphan`` fails on keys **without any trace**
        only; add ``orphan-uncertain`` (or use ``any``) to gate on the others
        too. A generic key such as ``tags`` can match by coincidence, which is
        why the key is not silently treated as used.
    * - References from extensions outside the run
      - A key is an orphan only when no *scanned* extension references it, so
        keys shared between your own extensions are handled by scanning them
        together — see :ref:`usage-orphans-cross-extension`. A reference coming
        from an extension that is not part of the run stays invisible and the
        key surfaces as a false orphan. Silence it with
        ``orphans.suppressions``.
    * - Very large source files are skipped
      - A file above 4 MB is not scanned. Reading it whole and (for PHP)
        expanding it into a syntax tree an order of magnitude larger would
        exhaust the memory limit and abort the run instead of producing a
        report. Nothing a translation reference lives in comes near that size;
        minified bundles under ``Resources/Public`` do.

False-positive handling
=======================

When the detector flags a key that is in fact referenced (for example, via a
dynamic call that the static scanners cannot resolve), use the
:ref:`per-extension configuration <configuration>` to silence it:

* ``orphans.suppressions`` — glob patterns matching translation **keys** to
  ignore
* ``orphans.ignorePaths`` — glob patterns matching **source files** whose
  references should not produce missing-reference findings

These two axes cover most legitimate false-positive cases without needing a
custom scanner.
