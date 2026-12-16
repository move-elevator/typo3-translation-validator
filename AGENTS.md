# AGENTS.md

Guidance for coding agents working in this repository.

## Project overview

TYPO3 extension `typo3_translation_validator` (`move-elevator/typo3-translation-validator`). Validates translation files and detects orphan and missing translation keys in TYPO3 extensions. It adds two CLI commands, `translations:validate` and `translations:orphans`, and builds on `move-elevator/composer-translation-validator`.

- Namespace: `MoveElevator\Typo3TranslationValidator\` (PSR-4, `Classes/`)
- Supported PHP and TYPO3 versions: `require` in `composer.json`

## Structure

- `Classes/Command/`: the console commands (`ValidateCommand`, `FindOrphansCommand`)
- `Classes/Scanner/`: reference scanners per source type (PHP, Fluid, TCA, TypoScript, FlexForm, JS, configuration, `domain:key` strings)
- `Classes/Detector/`: orphan and missing reference detection, baseline and suppression matching
- `Classes/Service/`: config loading, extension discovery, baseline storage, report building
- `Classes/Renderer/`: report output (CLI, JSON, GitHub annotations)
- `Classes/Resolver/`, `Classes/Result/`, `Classes/Exception/`, `Classes/Utility/`: supporting code
- `Configuration/`: `Services.yaml`
- `Resources/`: language file and extension icon
- `Tests/Unit/` and `Tests/Functional/`: PHPUnit tests, mirror `Classes/`
- `Tests/Acceptance/Fixtures/packages/`: fixture extensions for the TYPO3 instances; `translation_test` ships intentionally broken translation files
- `Tests/CGL/`: isolated Composer project with the code style, static analysis and migration tooling. Its `composer.lock` is committed and updated by Renovate, so tool releases only reach CI through a Renovate PR
- `Documentation/`: RST documentation for docs.typo3.org (`composer docs` renders it locally)
- `.ddev/`: managed by the DDEV add-on `konradmichalik/ddev-typo3-multi-version-extension`, never edited by hand. Project additions: `commands/web/check-ext`, `docker-compose.zz-project.yaml`, `.setup/project.sh` (Composer plugin allowance and the fixture extensions for the sandboxes)

## Development commands

Requires [DDEV](https://ddev.readthedocs.io/en/stable/).

```bash
ddev start
ddev composer install
ddev install all                      # TYPO3 instances for every supported major
ddev composer cgl lint                # Composer, EditorConfig, language files, PHP CS Fixer
ddev composer cgl fix                 # auto-fix
ddev composer cgl sca                 # PHPStan
ddev composer cgl migration           # Rector
ddev composer cgl analyze             # missing and unused Composer dependencies
ddev composer lint:translations       # run both commands against this extension
```

Run the commands against an instance:

```bash
ddev 14 typo3 translations:validate translation_test
ddev 14 typo3 translations:orphans translation_test --include-missing
ddev 14 typo3 cache:flush             # after changing constructors or Services.yaml
ddev check-ext georgringer/news       # install a Packagist extension and run both commands
```

DDEV strips one level of backslashes, so double them in arguments such as `--only`.

## Testing

```bash
ddev composer test                    # unit and functional tests, no coverage
ddev composer test:unit
ddev composer test:functional
ddev composer test:coverage           # pcov
```

Unit tests use `konradmichalik/ttt`, registered as PHPUnit extension in `phpunit.xml`. Set global state (`$GLOBALS['TYPO3_CONF_VARS']`, TCA, environment variables, time) through ttt attributes, not by hand. Both PHPUnit configs fail on warnings and risky tests. Functional tests use SQLite unless `typo3DatabaseDriver` is set in the environment.

CI runs the reusable `tests-typo3` workflow on the PHP and TYPO3 versions in `.github/workflows/tests.yml`, with highest and lowest dependencies, plus CGL, a security workflow and OpenSSF Scorecard.

## Code style and static analysis

- `declare(strict_types=1)` in every PHP file, `final readonly` where sensible
- PHP CS Fixer with `konradmichalik/php-cs-fixer-preset` (`Tests/CGL/.php-cs-fixer.php`). It generates the license header, run `ddev composer cgl fix:php`
- PHPStan with `konradmichalik/phpstan-typo3-preset`, level 8 or higher (`Tests/CGL/phpstan.neon`). Exceptions go below the marked line with a comment, the baseline is a last resort
- Dead code detection (`shipmonk/dead-code-detector` with `konradmichalik/phpstan-typo3-dead-code`) runs inside `sca`. Usages in tests do not count. Public API that nothing in the repository calls needs `@api`
- The ttt rule `ttt.directGlobalState` flags direct changes of `$GLOBALS`, `putenv()` and singletons in tests. Use the ttt attribute instead
- Read the current time from the injected `Context` (`$this->context->getAspect('date')`). `time()`, `date()` without a timestamp and `new DateTimeImmutable()` without an argument are disallowed in `Classes/`. Tests that reach such code need `#[FreezeTime]` from ttt
- Exception codes are checked by `konradmichalik/phpstan-exception-codes`: every `throw` needs a code between `1000000000` and `2147483647`, and a code is thrown in one place only
- Rector migrates to the lowest supported PHP and TYPO3 versions (`Tests/CGL/rector.php`)

## Git workflow

- Branch from `main`, open a pull request
- Commit format: `<type>: <description>` with type one of `feat`, `fix`, `refactor`, `docs`, `test`, `chore`, `perf`, `ci`
- The type is mandatory on commits and on PR titles. `.github/workflows/pr-labels.yml` turns it into a label and `.github/release.yml` sorts the generated release notes by it: `feat` and `perf` are Improved, `fix` is Fixed, `docs` is Documentation, `chore(deps)` is Dependencies, `refactor`, `test`, `ci`, `build`, `style`, `release` and `chore` are Changed. The scope `security` (`fix(security):`) marks a security fix, a `!` (`feat!:`) a breaking change
- No co-author trailers
