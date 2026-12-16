<div align="center">

![Extension icon](Resources/Public/Icons/Extension.png)

# TYPO3 extension `typo3_translation_validator`

[![Latest Stable Version](https://typo3-badges.dev/badge/typo3_translation_validator/version/shields.svg)](https://extensions.typo3.org/extension/typo3_translation_validator)
[![Supported TYPO3 versions](https://typo3-badges.dev/badge/typo3_translation_validator/typo3/shields.svg)](https://extensions.typo3.org/extension/typo3_translation_validator)
[![Supported PHP Versions](https://img.shields.io/packagist/dependency-v/move-elevator/typo3-translation-validator/php?logo=php)](https://packagist.org/packages/move-elevator/typo3-translation-validator)
[![CGL](https://img.shields.io/github/actions/workflow/status/move-elevator/typo3-translation-validator/cgl.yml?label=cgl&logo=github)](https://github.com/move-elevator/typo3-translation-validator/actions/workflows/cgl.yml)
[![Tests](https://img.shields.io/github/actions/workflow/status/move-elevator/typo3-translation-validator/tests.yml?label=tests&logo=github)](https://github.com/move-elevator/typo3-translation-validator/actions/workflows/tests.yml)
[![License](https://poser.pugx.org/move-elevator/typo3-translation-validator/license)](LICENSE.md)

</div>

Validates translation files and detects orphan translation keys in TYPO3 extensions.

A missing or renamed translation key fails silently: TYPO3 falls back to the
raw key or an empty label, and nobody notices until it's live. This extension
catches two classes of these problems from the command line and in CI:

- **Broken XLIFF files** — missing keys, duplicates, broken HTML, placeholder drift, schema violations
- **Keys out of sync with your code** — keys defined in XLIFF but never used (*orphans*), and code referencing keys that don't exist (*missing references*, with file and line)

Built on [`move-elevator/composer-translation-validator`](https://move-elevator.github.io/composer-translation-validator/),
wrapped in TYPO3-native CLI ergonomics with CI-gate support.

> [!WARNING]
> This package is in early development stage and may change significantly in the future. I am working steadily to release a stable version as soon as possible.

## ✨ Features

### [`translations:validate`](Documentation/Usage/Validate.rst) — keep XLIFF files healthy

![command-validate.png](Documentation/Images/command-validate.png)

Checks the XLIFF translation files of one or more extensions for structural
problems — before they ship to production or reach a translator. Wires
[11 upstream validators](https://move-elevator.github.io/composer-translation-validator/reference/validators.html)
(missing/extra keys, duplicates, broken HTML, placeholder drift, encoding,
naming conventions, schema, …) into a single TYPO3 command.

<details>
<summary>Full validator list</summary>

| Validator | Detects |
|-----------|---------|
| [Mismatch](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#mismatchvalidator) | Missing / extra keys between source and target |
| [DuplicateKeys](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#duplicatekeysvalidator) | Duplicate `trans-unit` ids within a file |
| [DuplicateValues](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#duplicatevaluesvalidator) | Identical translation text under different keys *(off by default — opt in via `--only=…DuplicateValuesValidator`)* |
| [EmptyValues](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#emptyvaluesvalidator) | Missing or whitespace-only translations |
| [Encoding](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#encodingvalidator) | Non-UTF-8 / BOM issues |
| [HtmlTag](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#htmltagvalidator) | Dropped or broken inline HTML |
| [KeyCount](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keycountvalidator) | Excessive key count per file |
| [KeyDepth](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keydepthvalidator) | Excessive nesting depth |
| [KeyNamingConvention](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keynamingconventionvalidator) | Keys that break the configured naming convention *(off by default — opt in via `--only=…KeyNamingConventionValidator`)* |
| [PlaceholderConsistency](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#placeholderconsistencyvalidator) | Placeholder mismatch and renamed tokens |
| [XliffSchema](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#xliffschemavalidator) | XLIFF DTD / schema violations |

</details>

### [`translations:orphans`](Documentation/Usage/Orphans.rst) — keep keys and code in sync

![command-orphan.png](Documentation/Images/command-orphan.png)

Compares your XLIFF catalog against the actual code, in both directions:

- **Orphans** — keys defined in XLIFF but never referenced anywhere
- **Missing references** — code pointing at keys that don't exist (with file and line, via `--include-missing`)

Eight scanners cover the full extension surface — Fluid templates, TCA, PHP,
remaining `Configuration/`, TypoScript, FlexForms, JS/JSON and `domain:key` strings. Scanning several
extensions in one run makes references between them count, so shared labels are
not reported as orphans. A **baseline** lets you adopt CI gating on a legacy
extension without fixing the whole backlog first.

<details>
<summary>Scanner coverage & baseline</summary>

| Scanner | Covers |
|---------|--------|
| [**FluidScanner**](Documentation/Reference/Scanners.rst#fluid-scanner) | `<f:translate>` in Fluid templates |
| [**TcaScanner**](Documentation/Reference/Scanners.rst#tca-scanner) | `Configuration/TCA` |
| [**PhpScanner**](Documentation/Reference/Scanners.rst#php-scanner) | `LocalizationUtility::translate`, `->sL` + configurable helpers |
| [**ConfigurationScanner**](Documentation/Reference/Scanners.rst#configuration-scanner) | remaining `Configuration/` files |
| [**TypoScriptScanner**](Documentation/Reference/Scanners.rst#typoscript-scanner) | `*.typoscript` / `*.tsconfig` |
| [**FlexFormScanner**](Documentation/Reference/Scanners.rst#flexform-scanner) | FlexForm data structures |
| [**JsScanner**](Documentation/Reference/Scanners.rst#js-scanner) | `LLL:` literals, `TYPO3.lang[...]` and `lll('key')` in JS/JSON |
| [**DomainReferenceScanner**](Documentation/Reference/Scanners.rst#domain-reference-scanner) | TYPO3 v14 `domain:key` strings outside Fluid |

- **Baseline / ratchet** (`--generate-baseline` + `--baseline`) — freeze current findings as an accepted snapshot; CI fails only on *new* findings introduced after that snapshot. Distinct from `orphans.suppressions`, which permanently excludes key patterns. See [Baseline in the `translations:orphans` docs](Documentation/Usage/Orphans.rst#usage-orphans-baseline).
- Per-extension YAML [configuration](Documentation/Configuration/Index.rst) with `orphans.suppressions` (key globs) and `orphans.ignorePaths` (source-path globs).

</details>

> [!IMPORTANT]
> **Limitations.** The scanners are static — they read code, they don't run it.
> Keys referenced via dynamic strings, database values or generated
> code can therefore be reported as **false positives**. Silence known cases
> permanently with `orphans.suppressions` / `orphans.ignorePaths` in
> `Configuration/TranslationValidator.yaml`, or use the
> [baseline](Documentation/Usage/Orphans.rst#usage-orphans-baseline) to accept
> the current backlog as a starting point.

## 🔥 Installation

### Requirements

* TYPO3 13.4 LTS or 14.3 LTS
* PHP 8.2, 8.3, 8.4, 8.5, or 8.6

### Composer

[![Packagist](https://img.shields.io/packagist/v/move-elevator/typo3-translation-validator?label=version&logo=packagist)](https://packagist.org/packages/move-elevator/typo3-translation-validator)
[![Packagist Downloads](https://img.shields.io/packagist/dt/move-elevator/typo3-translation-validator?color=brightgreen)](https://packagist.org/packages/move-elevator/typo3-translation-validator)

```bash
composer require --dev move-elevator/typo3-translation-validator
```

### TER

[![TER downloads](https://typo3-badges.dev/badge/typo3_translation_validator/downloads/shields.svg)](https://extensions.typo3.org/extension/typo3_translation_validator)

Download the zip file from [TYPO3 extension repository (TER)](https://extensions.typo3.org/extension/typo3_translation_validator). The package bundles the libraries TYPO3 does not ship, so the extension also works without Composer. Composer remains the recommended way.

## 🚀 Quick start

```bash
# Validate one or more extensions
vendor/bin/typo3 translations:validate my_extension
vendor/bin/typo3 translations:validate ext_a ext_b ext_c

# Validate every extension of a given vendor (or vendors)
vendor/bin/typo3 translations:validate --vendor=move-elevator
vendor/bin/typo3 translations:validate --vendor=acme,move-elevator

# Strict CI mode with GitHub Actions annotations
vendor/bin/typo3 translations:validate my_extension --fail-on=warning --format=github

# Detect orphan (unused) translation keys
vendor/bin/typo3 translations:orphans my_extension

# Bidirectional: also report references to undefined keys (with file/line)
vendor/bin/typo3 translations:orphans my_extension --include-missing

# CI gate: fail when any finding appears
vendor/bin/typo3 translations:orphans my_extension --fail-on=any

# Adopt CI gating on a legacy extension: freeze the backlog, then fail only on new findings
vendor/bin/typo3 translations:orphans my_extension --generate-baseline
vendor/bin/typo3 translations:orphans my_extension --baseline --fail-on=any
```

## 📚 Documentation

| Topic | Location |
|-------|----------|
| Introduction & concepts            | [`Documentation/Introduction/Index.rst`](Documentation/Introduction/Index.rst) |
| `translations:validate` reference  | [`Documentation/Usage/Validate.rst`](Documentation/Usage/Validate.rst) |
| `translations:orphans` reference   | [`Documentation/Usage/Orphans.rst`](Documentation/Usage/Orphans.rst) |
| Per-extension configuration        | [`Documentation/Configuration/Index.rst`](Documentation/Configuration/Index.rst) |
| Validators (this extension)        | [`Documentation/Reference/Validators.rst`](Documentation/Reference/Validators.rst) · [upstream](https://move-elevator.github.io/composer-translation-validator/reference/validators.html) |
| Scanners                           | [`Documentation/Reference/Scanners.rst`](Documentation/Reference/Scanners.rst) |
| Upstream getting started           | [composer-translation-validator docs](https://move-elevator.github.io/composer-translation-validator/getting-started/) |
| Upstream configuration schema      | [upstream](https://move-elevator.github.io/composer-translation-validator/configuration/) |
| Local development                  | [`CONTRIBUTING.md`](CONTRIBUTING.md) |

> [!NOTE]
> The documentation is published on
> [docs.typo3.org](https://docs.typo3.org/p/move-elevator/typo3-translation-validator/main/en-us/).

## 🧑‍💻 Contributing

Please have a look at [`CONTRIBUTING.md`](CONTRIBUTING.md).

## ⭐ License

This project is licensed under [GNU General Public License 2.0 (or later)](LICENSE.md).
