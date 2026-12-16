..  include:: /Includes.rst.txt

..  _ci:

======================
Continuous Integration
======================

The extension ships with three CLI output formats designed for CI use:

*   ``cli`` — human-readable tables (default)
*   ``json`` — machine-parseable output for custom integrations
*   ``github`` — GitHub Actions ``::error`` / ``::warning`` annotations

Both commands accept positional extension keys or ``--vendor=<name>`` to fan
out across every extension owned by one or more vendors. The fail-gate
grammar differs:

*   ``translations:validate`` — ``--fail-on=warning|error`` (or the equivalent
    ``--strict`` for warning level)
*   ``translations:orphans`` — ``--fail-on=orphan|orphan-uncertain|missing|any``

Adopting orphan detection on an existing extension
==================================================

Extensions with a backlog of orphans would fail ``--fail-on`` from day one.
Freeze the current findings into a committed baseline and let CI fail only on
findings introduced *afterwards* (the PHPStan/Psalm ratchet pattern) — see the
:ref:`baseline workflow <usage-orphans-baseline>` for the commands, file format
and stale-entry handling.

GitHub Actions
==============

..  code-block:: yaml
    :caption: .github/workflows/translations.yml

    name: Translations
    on:
      push:
        branches: [main]
      pull_request:

    jobs:
      validate:
        runs-on: ubuntu-latest
        steps:
          - uses: actions/checkout@v4
          - uses: shivammathur/setup-php@v2
            with:
              php-version: '8.3'
              tools: composer:v2
          - run: composer install --no-progress
          - run: vendor/bin/typo3 translations:validate --vendor=my_vendor --fail-on=warning --format=github
          - run: vendor/bin/typo3 translations:orphans --vendor=my_vendor --include-missing --fail-on=any --format=github

Replace ``--vendor=my_vendor`` with a comma-separated list
(``--vendor=acme,my_vendor``) or list extension keys explicitly
(``translations:validate ext_a ext_b ext_c``).

Run ``push`` on the default branch only (replace ``main`` if yours differs).
With ``branches: ['**']`` every pull request runs twice, once for the push and
once for the ``pull_request`` event.

GitLab CI
=========

..  code-block:: yaml
    :caption: .gitlab-ci.yml

    translations:
      image: php:8.3-cli
      stage: test
      before_script:
        - apt-get update && apt-get install -y unzip git
        - curl -sS https://getcomposer.org/installer | php
        - php composer.phar install --no-progress
      script:
        - vendor/bin/typo3 translations:validate --vendor=my_vendor --fail-on=warning
        - vendor/bin/typo3 translations:orphans --vendor=my_vendor --include-missing --fail-on=any

Recommended Composer scripts
============================

Keep the commands in a Composer script named ``lint:translations`` and call it
from CI with ``composer lint:translations``, so local runs and CI use the same
setup. Generate the baseline once with ``--generate-baseline`` and commit it
before you add ``--baseline``, otherwise the command fails on the missing file:

..  code-block:: json
    :caption: composer.json

    {
        "scripts": {
            "lint:translations": [
                "typo3 translations:validate my_extension --fail-on=error",
                "typo3 translations:orphans my_extension --include-missing --baseline --fail-on=any"
            ]
        }
    }

``--baseline`` makes the orphan check fail only on findings introduced after
the committed baseline was taken, see the
:ref:`baseline workflow <usage-orphans-baseline>`. Extensions without a backlog
can drop ``--baseline``.
