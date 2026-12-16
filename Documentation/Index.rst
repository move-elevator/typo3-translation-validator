..  include:: /Includes.rst.txt

..  _start:

=====================
Translation Validator
=====================

:Extension key:
    `typo3_translation_validator <https://extensions.typo3.org/extension/typo3_translation_validator>`__

:Package name:
    `move-elevator/typo3-translation-validator <https://packagist.org/packages/move-elevator/typo3-translation-validator>`__

:Version:
    |release|

:Language:
    en

:Author:
    `Konrad Michalik <https://konradmichalik.dev>`__ & contributors

:License:
    This extension documentation is published under the
    `CC BY-NC-SA 4.0 <https://creativecommons.org/licenses/by-nc-sa/4.0/>`__
    (Creative Commons) license.

----

..  figure:: /Images/logo.svg
    :alt: Translation Validator extension icon
    :align: center
    :width: 200px

This TYPO3 extension validates translation files and detects orphan translation keys.
It wraps the `composer-translation-validator <https://github.com/move-elevator/composer-translation-validator>`__
library with TYPO3-native CLI ergonomics: pass an extension key instead of an absolute path,
validate all your extensions at once, and integrate cleanly with ``vendor/bin/typo3``.

----

..  card-grid::
    :columns: 1
    :columns-md: 2
    :gap: 4
    :card-height: 100

    ..  card::  Introduction

        High-level overview: what the extension does, why a TYPO3-specific
        wrapper, and when to use which command.

        ..  card-footer::   :ref:`Start here <introduction>`
            :button-style: btn btn-secondary stretched-link

    ..  card::  Installation

        Install the extension via Composer or from the TER and learn which TYPO3 and PHP versions are supported.

        ..  card-footer::   :ref:`Get started <installation>`
            :button-style: btn btn-secondary stretched-link

    ..  card::  Validation

        Validate translation files of single or multiple extensions: missing keys,
        duplicates, placeholders, HTML-tag drift, schema compliance.

        ..  card-footer::   :ref:`translations:validate <usage-validate>`
            :button-style: btn btn-secondary stretched-link

    ..  card::  Orphan detection

        Detect unused translation keys by diffing XLIFF sources against
        references across all of an extension's source layers. Bidirectional
        mode also catches typo'd / dangling references; a baseline mode supports
        incremental CI adoption.

        ..  card-footer::   :ref:`translations:orphans <usage-orphans>`
            :button-style: btn btn-secondary stretched-link

    ..  card::  Reference

        Background on the 11 validators (9 run by default, 2 are opt-in)
        driving ``translations:validate`` and the eight scanners feeding ``translations:orphans``.

        ..  card-footer::   :ref:`Validators and scanners <reference>`
            :button-style: btn btn-secondary stretched-link

    ..  card::  Configuration

        Per-extension settings for validators and orphan detection via
        ``Configuration/TranslationValidator.yaml`` — suppressions,
        ``ignorePaths``, translation helpers and validator overrides.

        ..  card-footer::   :ref:`View configuration options <configuration>`
            :button-style: btn btn-secondary stretched-link

    ..  card::  Continuous Integration

        Integrate the validator into your GitHub Actions or GitLab CI pipelines.

        ..  card-footer::   :ref:`CI snippets <ci>`
            :button-style: btn btn-secondary stretched-link


..  toctree::
    :hidden:

    Introduction/Index
    Installation/Index
    Usage/Index
    Reference/Index
    Configuration/Index
    ContinuousIntegration/Index
