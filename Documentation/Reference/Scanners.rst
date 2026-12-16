..  include:: /Includes.rst.txt

..  _reference-scanners:

========
Scanners
========

:Used by:
    :ref:`translations:orphans <usage-orphans>`

The orphan detector is fed by a registered set of scanners, each focused on one
source layer of a TYPO3 extension. Eight scanners ship with the extension —
:ref:`TcaScanner <tca-scanner>` for ``Configuration/TCA``, :ref:`FluidScanner
<fluid-scanner>` for templates, :ref:`PhpScanner <php-scanner>` for
``Classes/``, :ref:`ConfigurationScanner <configuration-scanner>` for the
rest of ``Configuration/`` plus the ``ext_*.php`` entry files,
:ref:`TypoScriptScanner <typoscript-scanner>` for ``*.typoscript`` /
``*.tsconfig``, :ref:`FlexFormScanner <flexform-scanner>` for FlexForm data
structures, :ref:`JsScanner <js-scanner>` for ``Resources/Public/``
JavaScript and JSON and :ref:`DomainReferenceScanner <domain-reference-scanner>`
for TYPO3 v14 ``domain:key`` strings outside Fluid.

All scanners skip ``node_modules/`` and ``vendor/`` directories below the
extension root: files of third-party packages are not references of the
extension.

Third-party developers can register custom scanners by implementing
``MoveElevator\Typo3TranslationValidator\Scanner\ScannerInterface`` and tagging
the service with ``typo3_translation_validator.scanner``. The automatic tagging
via ``_instanceof`` in this extension's ``Services.yaml`` only applies to its own
services, so a third-party extension adds the tag itself.

Dynamic key candidates
======================

A key assembled at runtime (``'status_' . $status``,
``<f:translate key="type.{type}" />``) cannot be checked as a reference. When
its static part is known, the scanner reports that prefix as a **dynamic
candidate** with file and line. An orphan whose key starts with such a prefix
is annotated with the construction site and a suppression pattern, and counts
as *possibly unused* (see :ref:`reference-limitations`).

PhpScanner, TcaScanner, ConfigurationScanner (PHP and YAML) and FluidScanner
report candidates. TypoScriptScanner, FlexFormScanner, JsScanner and
DomainReferenceScanner do not.


..  _tca-scanner:

TcaScanner
==========

:Scope:     ``Configuration/TCA/**/*.php``
:Tech:      Static analysis — direct ``LLL:EXT:`` literals plus statically
            resolvable concatenations.
:Detected:  every ``'LLL:EXT:...'`` literal in the parsed token stream — labels,
            descriptions, ``items`` arrays, dynamic select options — **and**
            concatenations whose dynamic part can be resolved:

            - a string-prefix variable
              (``$ll = 'LLL:EXT:my_ext/.../locallang_db.xlf:'; $ll . 'field.label'``)
            - the pervasive ``'LLL:EXT:' . self::EXT_KEY . '/…:key'`` idiom —
              the class constant in the extension-key slot (directly after the
              ``LLL:EXT:`` prefix) is looked up in the class-constant index of
              the extension. Only when it cannot be resolved, the scanned
              extension's own key is substituted there.

:Ignored:   ``//``, ``#``, ``/* */`` comments; variable interpolation
            (``"foo {$bar}"``); concatenations whose **key fragment** is dynamic
            (``'LLL:EXT:…:' . $code``).

..  code-block:: php

    // Detected: plain literal
    'label' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:field.label',

    // Detected: $ll prefix concat
    $ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:';
    return [
        'label' => $ll . 'field.label',
    ];

    // Detected: 'LLL:EXT:' . CONST . '/…:key' — the constant is resolved, the extension key is the fallback
    'label' => 'LLL:EXT:' . Configuration::EXT_KEY . '/Resources/Private/Language/locallang_db.xlf:field.label',

    // Skipped: dynamic key fragment
    'label' => 'LLL:EXT:my_ext/.../locallang_db.xlf:' . $context,


..  _fluid-scanner:

FluidScanner
============

:Scope:     ``Resources/Private/**/*.{html,xhtml}``
:Tech:      Matches both ``<f:translate>`` attribute and
            ``{f:translate(...)}`` inline syntax; comments are stripped first.
:Detected:  six ``f:translate`` forms (any namespace prefix is recorded as a
            reference, but only ``f`` and prefixes declared for the core Fluid
            ViewHelpers are checked for missing keys):

            - **Full LLL** — ``<f:translate key="LLL:EXT:foo/locallang.xlf:bar" />``
            - **id alias** — ``<f:translate id="LLL:EXT:..." />`` (Fluid treats
              ``id`` as an alias for ``key``)
            - **Implicit mode** — ``<f:translate key="button.submit" />``
              resolves to ``LLL:EXT:<scanned-ext>/Resources/Private/Language/locallang.xlf:button.submit``
            - **extensionName attribute** — ``<f:translate key="error" extensionName="OtherExt" />``
              normalises ``OtherExt`` to ``other_ext`` (snake_case)
            - **v14 domain attribute** — ``<f:translate domain="ext.form.tabs" key="hello" />``
              resolves to the label file TYPO3 maps to that domain, following
              core's ``TranslationDomainMapper``: subdirectories become
              segments, ``UpperCamelCase`` becomes ``snake_case``,
              ``locallang.xlf`` is ``messages``, ``locallang_x.xlf`` is ``x`` and
              ``Configuration/Sets/<Name>/labels.xlf`` is ``sets.<name>``. A
              file without ``locallang`` in its name wins over ``locallang_*``,
              which wins over ``locallang.xlf``. A domain no file maps to falls
              back to the naming convention (``ext.toolbar`` →
              ``locallang_toolbar.xlf``)
            - **v14 domain short-form** — ``<f:translate key="ext.messages:hello" />``
              identical to the attribute form above, the domain may name another
              installed extension

:Ignored:   ``<f:comment>...</f:comment>``, HTML comments and CDATA blocks are
            stripped before matching; variable keys
            (``<f:translate key="{dynamic}" />``) are skipped.

..  code-block:: html

    <!-- Detected: full LLL -->
    <f:translate key="LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome" />

    <!-- Detected: implicit resolves against scanned extension's locallang.xlf -->
    <f:translate key="button.submit" />

    <!-- Detected: extensionName overrides target extension -->
    <f:translate key="error.required" extensionName="OtherExt" />

    <!-- Skipped: variable key -->
    <f:translate key="{dynamicKey}" />

A ``f:translate`` carrying an explicit ``default`` argument (in either syntax,
including an empty ``default=""`` / ``default: ''``) is still recorded as a
reference, but flagged as having a fallback. Such references cannot fail at
runtime, so they are exempt from :ref:`missing-reference
<reference-missing-references>` reporting. The same holds for text between the
opening and closing tag (``<f:translate key="x">List</f:translate>``), which
TYPO3 renders as the default.

``translate`` ViewHelpers of another namespace than ``f`` (for example
``{freeCap:translate(key: 'notice')}``) are recorded as references, so the key
still counts as used, but they are exempt from missing-reference reporting
too: they resolve by their own rules. A prefix the template binds to the core
ViewHelpers (``xmlns:core="http://typo3.org/ns/TYPO3/CMS/Fluid/ViewHelpers"``
or ``{namespace core=TYPO3\CMS\Fluid\ViewHelpers}``) counts as ``f``.


..  _php-scanner:

PhpScanner
==========

:Scope:     ``Classes/**/*.php``
:Tech:      AST-based — recognises translation calls plus loose ``LLL:EXT:``
            literals and statically resolvable concatenations. Comments and
            docblocks are never matched.
:Detected:  four patterns:

            - ``LocalizationUtility::translate('key', 'extName')`` — short form
              (with ``use ...\\LocalizationUtility``) and fully-qualified
              (``\TYPO3\CMS\Extbase\Utility\LocalizationUtility::translate(...)``).
              The second argument is treated as ``extensionName`` and normalised
              like the Fluid attribute.
            - ``$languageService->sL('LLL:EXT:...')`` — any receiver works
              (``$GLOBALS['LANG']->sL(...)``, ``$this->getLanguageService()->sL(...)``,
              custom variable names). The argument must start with ``LLL:EXT:`` to be
              counted, since ``sL`` is occasionally used for plain text.
            - **configured helper methods** — when ``translationHelperMethods``
              is set (see :ref:`Configuration <configuration>`), calls such as
              ``$this->translate('header.greeting')`` or
              ``TranslateUtility::getLll('header.greeting')`` count as references
              to the bare key in the extension's default ``locallang.xlf``.
            - **loose ``LLL:EXT:`` literals and concatenations** in plain code —
              array configs, flash-message definitions and registration arrays
              that are not ``translate()`` calls — including the
              ``'LLL:EXT:' . self::EXT_KEY . '/…:key'`` idiom (same extension-key
              substitution as the :ref:`TcaScanner <tca-scanner>`).

:Ignored:   docblocks and comments (never string-literal nodes); variable
            arguments (``LocalizationUtility::translate($key, 'ext')``); a dynamic
            key fragment (``'error.' . $code``); ``sprintf`` and other dynamic
            constructs.

..  code-block:: php

    // Detected: short form
    use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
    return LocalizationUtility::translate('greeting', 'my_ext');

    // Detected: $languageService->sL with explicit LLL
    return $GLOBALS['LANG']->sL('LLL:EXT:my_ext/.../locallang_be.xlf:module.title');

    // Detected: loose literal / concat in a config array (not a translate() call)
    $flash = ['title' => 'LLL:EXT:' . Configuration::EXT_KEY . '/Resources/Private/Language/locallang_be.xlf:message.saved'];

    // Skipped as reference: dynamic key fragment (reported as dynamic candidate)
    return LocalizationUtility::translate('error.' . $code, 'my_ext');

    // Skipped: variable argument
    return LocalizationUtility::translate($key, 'my_ext');


..  _configuration-scanner:

ConfigurationScanner
====================

:Scope:     ``Configuration/**/*.{php,yaml,yml}`` (excluding
            ``Configuration/TCA/`` — that is :ref:`TcaScanner <tca-scanner>`'s
            territory) plus the two root entry files ``ext_localconf.php`` and
            ``ext_tables.php``.
:Tech:      Static analysis for PHP (literals + resolvable concatenations) and
            plain-string matching for YAML; optionally resolves configured
            :ref:`translationHelperMethods <configuration>`.
:Detected:  ``LLL:EXT:...`` literals **and statically resolvable concatenations**
            in PHP arrays (Backend modules, AJAX routes, Dashboard widgets,
            custom service definitions) — including the
            ``'LLL:EXT:' . Configuration::EXT_KEY . '/…:key'`` idiom that
            dependency-injection config in ``Configuration/Services.php``
            commonly uses to register dashboard widget titles and descriptions —
            and ``LLL:EXT:...`` literals in YAML files (``Services.yaml``,
            ``Site/Set/<set>/config.yaml``, ``Backend/Routes.yaml``); when
            ``translationHelperMethods`` is configured, helper calls like
            ``TranslateUtility::getLll('key')`` are resolved via AST.
:Ignored:   ``Configuration/TCA/**`` (delegated to :ref:`TcaScanner
            <tca-scanner>`); variable arguments; bare ``LLL:EXT:…:`` prefixes
            without a key; concatenations whose **key fragment** is dynamic.

The split mirrors how TYPO3 extensions are laid out: TCA carries the bulk of
database-bound labels and warrants its own scanner, while the rest of
``Configuration/`` holds module, route and widget label references. The
``EXT_KEY``-constant idiom is resolved in both.

..  code-block:: php

    // Detected in Configuration/Backend/Modules.php
    return [
        'web_demo' => [
            'title' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:module.title',
        ],
    ];

A backend module's ``labels`` that names a whole label file
(``'labels' => 'LLL:EXT:my_ext/…/locallang_mod.xlf'``) or a domain
(``'labels' => 'my_ext.modules.news'``) is expanded to the keys TYPO3 reads from
it: ``mlang_tabs_tab``, ``mlang_labels_tabdescr`` and ``mlang_labels_tablabel``
for a file, ``title``, ``description`` and ``short_description`` for a domain.
They count as used, but are never reported as missing, since a module needs
only some of them.

..  code-block:: php

    // Detected in Configuration/Services.php — EXT_KEY constant fills the extension-key slot
    $services->set('dashboard.widget.contentPlanner-configurable')
        ->arg('$title', 'LLL:EXT:' . Configuration::EXT_KEY . '/Resources/Private/Language/locallang.xlf:widgets.configurable.title');

..  code-block:: yaml

    # Detected in Configuration/Site/Set/my_set/config.yaml
    label: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:set.label'


..  _typoscript-scanner:

TypoScriptScanner
=================

:Scope:     ``Configuration/**/*.{typoscript,tsconfig}`` and
            ``ext_conf_template.txt``
:Tech:      Matches keyed ``LLL:EXT:...:<key>`` references in the raw file.
:Detected:  ``LLL:EXT:`` references in TypoScript setup/constants and page/user
            TSconfig — plugin titles, ``templateLayouts``, backend-layout labels,
            ``mod.*`` wizard and module labels, and the ``label=LLL:EXT:…``
            options of the extension configuration template.
:Ignored:   legacy ``.ts`` / ``.txt`` TypoScript files (use the modern
            ``.typoscript`` / ``.tsconfig`` extensions); whole-file references
            without a ``:key`` suffix.

..  code-block:: typoscript

    # Detected in Configuration/TypoScript/setup.typoscript
    plugin.tx_my.view.templateLayouts.1 = LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:layout.default


..  _flexform-scanner:

FlexFormScanner
===============

:Scope:     ``Configuration/FlexForms/**/*.xml``
:Tech:      Matches keyed ``LLL:EXT:...:<key>`` references in the raw XML —
            both element text and attribute values.
:Detected:  sheet titles, field labels and item labels referenced via
            ``LLL:EXT:`` in FlexForm data structures.
:Ignored:   whole-file references without a ``:key`` suffix.

..  code-block:: xml

    <!-- Detected in Configuration/FlexForms/flexform_main.xml -->
    <label>LLL:EXT:my_ext/Resources/Private/Language/locallang_flex.xlf:field.title</label>


..  _js-scanner:

JsScanner
=========

:Scope:     ``Resources/Public/**/*.{js,mjs,json}``
:Tech:      Matches keyed ``LLL:EXT:`` literals (all file types) plus bare-key
            accesses and ``~labels/<domain>`` imports (``.js`` / ``.mjs`` only).
:Detected:  explicit ``LLL:EXT:`` literals; bare-key accesses
            ``TYPO3.lang['key']`` (also ``TYPO3.lang?.['key']``),
            ``TYPO3.lang.key`` and the ``lll('key')`` helper of
            ``@typo3/core/lit-helper.js``; and, for TYPO3 v14,
            ``import labels from '~labels/<domain>'`` together with
            ``labels.get('key')``, resolved through the domain map.
:Ignored:   dynamic keys (``TYPO3.lang[variable]``); whole-file references
            without a ``:key`` suffix.

A bare key names no file: scripts get it from whichever label file was passed
to ``addInlineLanguageLabelFile()``. It therefore points at **every** label file
of the scanned extension that defines it, and is reported as missing only when
no file does (then against the default ``locallang.xlf``).

An access followed by a ``||`` or ``??`` fallback is exempt from
:ref:`missing-reference <reference-missing-references>` reporting — the JS analog
of a Fluid ``default``.

..  code-block:: javascript

    // Detected: explicit LLL literal
    const label = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:btn.save';

    // Detected: bracket access resolves against the extension's locallang.xlf
    alert(TYPO3.lang['confirm.delete']);

    // Detected: optional-chaining bracket access
    const text = TYPO3.lang?.['button.modal.footer.close'] || 'Close';

    // Detected, but exempt from missing-reference reporting (carries a fallback)
    const label = TYPO3.lang['paste.modal.paste'] || 'Paste record';

    // Skipped: dynamic key
    alert(TYPO3.lang[dynamicKey]);


..  _domain-reference-scanner:

DomainReferenceScanner
======================

:Scope:     ``Classes/``, ``Configuration/``, ``Resources/Private/`` and
            ``ext_localconf.php`` / ``ext_tables.php``; ``*.php``, ``*.yaml``, ``*.yml``,
            ``*.typoscript``, ``*.tsconfig``, ``*.xml`` (Fluid templates stay with the FluidScanner).
:Tech:      Regular expressions.
:Detected:  TYPO3 v14 ``domain:key`` strings such as
            ``'my_ext.messages:button.save'`` and the two-argument
            ``->translate('key', 'my_ext.messages')``.
:Ignored:   strings whose domain no label file of the named extension maps to
            (``localhost:8080``, ``foo.bar:baz``), extensions that are not
            installed, and ``LLL:EXT:`` strings.

A string only counts when its domain exists in the domain map of the extension
named in it, following the same rules as core's ``TranslationDomainMapper``.
That keeps arbitrary text of the shape ``a.b:c`` out of the results. Unlike a
``domain`` argument in Fluid, a domain without a label file is not guessed
from the naming convention, so a typo in such a string is not reported as a
missing reference.

..  code-block:: php

    // Detected
    $label = $languageService->translate('button.save', 'my_ext.messages');
    $title = 'my_ext.backend.modules:tca.title';

    // Skipped: no label file maps to this domain
    $address = 'localhost:8080';
