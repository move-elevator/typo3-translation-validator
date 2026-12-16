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

namespace MoveElevator\Typo3TranslationValidator\Tests\Unit\Scanner;

use MoveElevator\Typo3TranslationValidator\Resolver\ReferenceNormalizer;
use MoveElevator\Typo3TranslationValidator\Scanner\AstTranslationExtractor;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * AstTranslationExtractorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class AstTranslationExtractorTest extends TestCase
{
    private AstTranslationExtractor $extractor;

    protected function setUp(): void
    {
        $this->extractor = new AstTranslationExtractor(new ReferenceNormalizer());
    }

    public function testCollectsLocalizationUtilityCalls(): void
    {
        $php = <<<'PHP'
<?php
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Demo {
    public function run(): ?string {
        return LocalizationUtility::translate('greeting', 'my_ext');
    }
}
PHP;

        $occurrences = $this->extractor->extract($php, 'demo.php', 'my_ext', 'Classes/Demo.php', []);

        self::assertCount(1, $occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:greeting', $occurrences[0]->key);
        self::assertSame('Classes/Demo.php', $occurrences[0]->file);
    }

    public function testCollectsConfiguredHelperCalls(): void
    {
        $php = <<<'PHP'
<?php
final class Demo {
    public function run(): string {
        return $this->translate('helper.key', 'fallback');
    }
    private function translate(string $key, string $fallback): string { return $fallback; }
}
PHP;

        $occurrences = $this->extractor->extract($php, 'demo.php', 'my_ext', 'Classes/Demo.php', ['translate']);

        self::assertCount(1, $occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:helper.key', $occurrences[0]->key);
    }

    public function testReturnsEmptyArrayForUnparseablePhp(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };
        $extractor = new AstTranslationExtractor(new ReferenceNormalizer(), $logger);

        self::assertSame([], $extractor->extract('<?php this is not valid', 'bad.php', 'my_ext', 'Classes/Bad.php', []));
        self::assertCount(1, $logger->messages);
        self::assertStringContainsString('bad.php', $logger->messages[0]);
    }

    public function testExtractWithDynamicPrefixesReturnsReferencesAndCandidatesFromOneParse(): void
    {
        $php = <<<'PHP'
<?php
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Demo {
    public function run(string $status): void {
        LocalizationUtility::translate('greeting', 'my_ext');
        LocalizationUtility::translate('state.' . $status, 'my_ext');
    }
}
PHP;

        $findings = $this->extractor->extractWithDynamicPrefixes($php, '/abs/Demo.php', 'my_ext', 'Classes/Demo.php', []);

        self::assertCount(1, $findings->occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:greeting', $findings->occurrences[0]->key);
        self::assertCount(1, $findings->dynamicCandidates);
        self::assertSame('state.', $findings->dynamicCandidates[0]->staticPrefix);
        self::assertSame('Classes/Demo.php', $findings->dynamicCandidates[0]->file);
    }

    public function testExtractWithDynamicPrefixesLogsAnUnparsableFileOnce(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };
        $extractor = new AstTranslationExtractor(new ReferenceNormalizer(), $logger);

        $findings = $extractor->extractWithDynamicPrefixes('<?php this is not valid', '/abs/bad.php', 'my_ext', 'Classes/Bad.php', []);

        self::assertSame([], $findings->occurrences);
        self::assertSame([], $findings->dynamicCandidates);
        self::assertCount(1, $logger->messages);
        self::assertStringContainsString('/abs/bad.php', $logger->messages[0]);
    }

    public function testReturnsEmptyArrayWhenNoCallsMatch(): void
    {
        $php = "<?php return ['foo' => 'bar'];";

        self::assertSame([], $this->extractor->extract($php, 'noop.php', 'my_ext', 'Classes/Noop.php', ['translate']));
    }

    public function testReportsLineNumbersFromAst(): void
    {
        $php = <<<'PHP'
<?php
namespace My\Ext;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Located {
    public function run(): ?string {
        return LocalizationUtility::translate('foo', 'my_ext');
    }
}
PHP;

        $occurrences = $this->extractor->extract($php, 'located.php', 'my_ext', 'Classes/Located.php', []);

        self::assertCount(1, $occurrences);
        self::assertSame(6, $occurrences[0]->line);
    }

    public function testReturnsReferenceOccurrenceInstances(): void
    {
        // Callers iterate the returned list — guarantee well-typed instances rather than tuples.
        $php = "<?php \$x->sL('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a');";

        $result = $this->extractor->extract($php, 't.php', 'my_ext', 'Classes/T.php', []);

        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a', $result[0]->key);
    }
}
