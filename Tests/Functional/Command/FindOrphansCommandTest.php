<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_translation_validator" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace MoveElevator\Typo3TranslationValidator\Tests\Functional\Command;

use DateTimeImmutable;
use MoveElevator\Typo3TranslationValidator\Command\FindOrphansCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Context\{Context, DateTimeAspect};
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * FindOrphansCommandTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class FindOrphansCommandTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'move-elevator/typo3-translation-validator',
        '../Tests/Acceptance/Fixtures/packages/translation_test',
        '../Tests/Acceptance/Fixtures/packages/translation_consumer',
    ];

    private CommandTester $commandTester;

    private string $baselineFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->commandTester = new CommandTester($this->get(FindOrphansCommand::class));
        $this->baselineFile = sys_get_temp_dir().'/typo3_translation_validator_baseline_'.bin2hex(random_bytes(8)).'.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->baselineFile);
        parent::tearDown();
    }

    public function testScansSingleExtensionAndReportsOrphans(): void
    {
        $exitCode = $this->commandTester->execute(['extensions' => ['translation_test']]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = $this->commandTester->getDisplay();
        self::assertStringContainsString('Extension: translation_test', $display);
        self::assertStringContainsString('orphan.legacy.title', $display);
    }

    public function testReportsOrphansFromXliff20Files(): void
    {
        // locallang_v2_orphans.xlf uses the TYPO3 v14 XLIFF 2.0 schema
        // (<unit><segment><source>) — orphan keys defined there must surface
        // alongside the v1.2 ones, proving the upstream parser's isVersion2
        // path is wired through DefinedKeyCollector end-to-end.
        $this->commandTester->execute(['extensions' => ['translation_test']]);

        $display = $this->commandTester->getDisplay();
        self::assertStringContainsString('orphan.v2.legacy.title', $display);
        self::assertStringContainsString('orphan.v2.deprecated.button', $display);
    }

    public function testFailsWhenFailOnOrphanIsSetAndOrphansExist(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--fail-on' => 'orphan',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
    }

    public function testIncludeMissingReportsBrokenReferencesWithFileAndLine(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--include-missing' => true,
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = $this->commandTester->getDisplay();
        self::assertMatchesRegularExpression('/missing reference/i', $display);
    }

    public function testReturnsFailureForInvalidFormat(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--format' => 'xml',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Invalid --format', $this->commandTester->getDisplay());
    }

    public function testCustomTranslationHelperKeyIsCountedAsReferenced(): void
    {
        // referenced.helper.title is referenced via $this->translate('…') in
        // HelperService.php. With `translationHelperMethods: [translate]` in
        // the fixture YAML this key must NOT appear as orphan.
        $this->commandTester->execute(['extensions' => ['translation_test']]);

        $display = $this->commandTester->getDisplay();
        self::assertStringNotContainsString('referenced.helper.title', $display);
    }

    public function testIgnorePathsSuppressesMissingReferencesFromMatchingFiles(): void
    {
        // SilencedService.php deliberately references a key that does not exist.
        // The fixture's `ignorePaths: ['Classes/Service/Ignored/**']` keeps that
        // finding out of the missing-reference report.
        $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--include-missing' => true,
        ]);

        $display = $this->commandTester->getDisplay();
        self::assertStringNotContainsString('does.not.exist.silenced', $display);
        self::assertStringNotContainsString('SilencedService.php', $display);
    }

    public function testGenerateBaselineWritesSnapshotFileAndExitsZero(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--generate-baseline' => true,
            '--baseline-file' => $this->baselineFile,
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertFileExists($this->baselineFile);
        $data = json_decode((string) file_get_contents($this->baselineFile), true, flags: \JSON_THROW_ON_ERROR);
        self::assertContains(
            'LLL:EXT:translation_test/Resources/Private/Language/locallang_orphans.xlf:orphan.legacy.title',
            $data['orphans'],
        );
    }

    public function testGenerateBaselineStampsDateFromDateAspect(): void
    {
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new DateTimeImmutable('2026-03-04 12:00:00')));

        $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--generate-baseline' => true,
            '--baseline-file' => $this->baselineFile,
        ]);

        $data = json_decode((string) file_get_contents($this->baselineFile), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('2026-03-04', $data['generatedAt']);
    }

    public function testBaselineSuppressesKnownOrphansSoFailOnPasses(): void
    {
        $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--generate-baseline' => true,
            '--baseline-file' => $this->baselineFile,
        ]);

        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--baseline' => true,
            '--baseline-file' => $this->baselineFile,
            '--fail-on' => 'orphan',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringNotContainsString('orphan.legacy.title', $this->commandTester->getDisplay());
    }

    public function testBaselineErrorsWhenFileMissing(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--baseline' => true,
            '--baseline-file' => $this->baselineFile,
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        // The error block wraps at the terminal width, which splits the message across lines
        self::assertStringContainsString('not found', preg_replace('/\s+/', ' ', $this->commandTester->getDisplay()) ?? '');
    }

    public function testKeysReferencedOnlyViaTypoScriptFlexFormOrJsAreNotReportedAsOrphans(): void
    {
        // Each of these keys lives in locallang_scanners.xlf and is referenced
        // exclusively from one non-PHP/Fluid/TCA source — proving the TypoScript,
        // FlexForm and JS scanners feed the orphan comparison end-to-end.
        $this->commandTester->execute(['extensions' => ['translation_test']]);

        $display = $this->commandTester->getDisplay();
        self::assertStringNotContainsString('scanner.typoscript.label', $display);
        self::assertStringNotContainsString('scanner.flexform.label', $display);
        self::assertStringNotContainsString('scanner.js.label', $display);
    }

    public function testEmitsJsonPayloadWhenFormatIsJson(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--format' => 'json',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $payload = json_decode($this->commandTester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertArrayHasKey('extensions', $payload);
        self::assertSame('translation_test', $payload['extensions'][0]['extension']);
    }

    public function testAnnotatesOrphanWithDynamicCandidateInCliOutput(): void
    {
        // orphan.history.record.set (locallang_orphans.xlf) shares its prefix
        // with the dangling `'…orphan.history.record.' . $actiontype` PHP
        // concatenation in Classes/Utility/DiffUtility.php.
        $exitCode = $this->commandTester->execute(['extensions' => ['translation_test']]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = $this->commandTester->getDisplay();
        self::assertStringContainsString('orphan.history.record.set', $display);
        self::assertStringContainsString('Classes/Utility/DiffUtility.php', $display);
        self::assertStringContainsString('orphan.history.record.*', $display);
    }

    public function testFailOnAnyGatesOnBothFindingKindsAndImpliesIncludeMissing(): void
    {
        // `any` is the documented CI gate. It expands to orphan+missing, and
        // pulling in `missing` has to switch on --include-missing implicitly,
        // otherwise the missing half of the gate could never trigger.
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--fail-on' => 'any',
        ]);

        $display = $this->commandTester->getDisplay();
        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('orphan', $display);
        self::assertStringContainsString('missing reference', $display);
    }

    public function testFailOnOrphanUncertainGatesOnOrphansWithADynamicHint(): void
    {
        // orphan.history.record.set carries a dynamic-key hint, so it counts as
        // possibly unused and only the uncertain gate sees it.
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--fail-on' => 'orphan-uncertain',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
    }

    public function testReturnsFailureForUnknownFailOnValue(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--fail-on' => 'orphan,nonsense',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Invalid --fail-on value "nonsense"', $this->commandTester->getDisplay());
    }

    public function testReturnsFailureWhenExtensionNotInstalled(): void
    {
        $exitCode = $this->commandTester->execute(['extensions' => ['does_not_exist']]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('does_not_exist', $this->commandTester->getDisplay());
    }

    public function testReportsStaleBaselineEntriesSoTheSnapshotCanBePruned(): void
    {
        file_put_contents($this->baselineFile, json_encode([
            'generatedAt' => '2020-01-01',
            'orphans' => ['LLL:EXT:translation_test/Resources/Private/Language/locallang_orphans.xlf:key.that.no.longer.exists'],
            'missingReferences' => [],
        ], \JSON_THROW_ON_ERROR));

        $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--baseline' => true,
            '--baseline-file' => $this->baselineFile,
        ]);

        self::assertStringContainsString('1 stale baseline entry no longer detected', $this->commandTester->getDisplay());
    }

    public function testGitHubAnnotationsAreEmittedWithoutHumanReadableNoise(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--include-missing' => true,
            '--format' => 'github',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        foreach (array_filter(explode("\n", trim($this->commandTester->getDisplay())), static fn (string $line): bool => '' !== $line) as $line) {
            self::assertStringStartsWith('::warning file=', $line);
        }
    }

    public function testAKeyUsedOnlyFromAnotherScannedExtensionIsNotAnOrphan(): void
    {
        // translation_consumer's Consumer.html is the only place that references
        // translation_test's `orphan.deprecated.button`.
        $this->commandTester->execute(['extensions' => ['translation_test']]);
        self::assertStringContainsString(
            'orphan.deprecated.button',
            $this->commandTester->getDisplay(),
            'scanned alone, the key has no visible reference and is an orphan',
        );

        $this->commandTester->execute(['extensions' => ['translation_test', 'translation_consumer']]);
        $display = $this->commandTester->getDisplay();
        self::assertStringNotContainsString(
            'orphan.deprecated.button',
            $display,
            'scanned together, the reference from translation_consumer is visible',
        );
        // Aggregation must not swallow genuine orphans on either side.
        self::assertStringContainsString('orphan.legacy.title', $display);
        self::assertStringContainsString('consumer.own.key', $display);
    }

    public function testUnknownExtensionFailsBeforeAnythingIsScanned(): void
    {
        $exitCode = $this->commandTester->execute(['extensions' => ['translation_test', 'does_not_exist']]);

        $display = $this->commandTester->getDisplay();
        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('does_not_exist', $display);
        self::assertStringNotContainsString('Extension: translation_test', $display);
    }
}
