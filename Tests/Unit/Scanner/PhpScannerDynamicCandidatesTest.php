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
use MoveElevator\Typo3TranslationValidator\Scanner\{AstTranslationExtractor, PhpScanner};
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * PhpScannerDynamicCandidatesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class PhpScannerDynamicCandidatesTest extends TestCase
{
    private string $extPath;
    private PhpScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-php-dyn-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Classes/Utility', 0o775, true);
        $this->scanner = new PhpScanner(new AstTranslationExtractor(new ReferenceNormalizer()));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReportsDynamicPrefixForDanglingConcatenation(): void
    {
        $this->writePhpFile('Classes/Utility/DiffUtility.php', <<<'PHP'
<?php
namespace My\Ext\Utility;
final class DiffUtility {
    public function label(string $actiontype): string {
        $ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:history.record.';
        return $ll . $actiontype;
    }
}
PHP);

        $candidates = $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates;

        self::assertCount(1, $candidates);
        self::assertSame('history.record.', $candidates[0]->staticPrefix);
        self::assertSame('Classes/Utility/DiffUtility.php', $candidates[0]->file);
    }

    public function testReportsDynamicPrefixForConcatenatedTranslateKey(): void
    {
        $this->writePhpFile('Classes/Utility/Validation.php', <<<'PHP'
<?php
namespace My\Ext\Utility;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
final class Validation {
    public function label(string $type): ?string {
        return LocalizationUtility::translate('validation.' . $type, 'my_ext');
    }
}
PHP);

        $candidates = $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates;

        self::assertCount(1, $candidates);
        self::assertSame('validation.', $candidates[0]->staticPrefix);
        self::assertSame(6, $candidates[0]->line);
    }

    public function testReportsDynamicPrefixForInterpolatedTranslateKey(): void
    {
        $this->writePhpFile('Classes/Utility/Validation.php', <<<'PHP'
<?php
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
return LocalizationUtility::translate("validation.$type", 'my_ext');
PHP);

        $candidates = $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates;

        self::assertSame('validation.', $candidates[0]->staticPrefix ?? null);
    }

    public function testReportsDynamicPrefixForConfiguredHelperWithConcatenatedKey(): void
    {
        mkdir($this->extPath.'/Configuration', 0o775, true);
        file_put_contents($this->extPath.'/Configuration/TranslationValidator.yaml', "orphans:\n  translationHelperMethods:\n    - getLabel\n");
        $this->writePhpFile('Classes/Utility/Helper.php', <<<'PHP'
<?php
return $this->getLabel('prefix.' . $x);
PHP);

        $candidates = $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates;

        self::assertSame('prefix.', $candidates[0]->staticPrefix ?? null);
    }

    public function testFullyLiteralTranslateKeyIsNotDynamic(): void
    {
        $this->writePhpFile('Classes/Utility/Static.php', <<<'PHP'
<?php
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
return LocalizationUtility::translate('validation.' . 'required', 'my_ext');
PHP);

        self::assertSame([], $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates);
    }

    public function testReturnsEmptyListWhenNothingIsDynamic(): void
    {
        $this->writePhpFile('Classes/Utility/Plain.php', <<<'PHP'
<?php
return ['x' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real_key'];
PHP);

        self::assertSame([], $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates);
    }

    private function writePhpFile(string $relativePath, string $content): void
    {
        $absolute = $this->extPath.'/'.$relativePath;
        $dir = dirname($absolute);
        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }
        file_put_contents($absolute, $content);
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);
        if (false === $items) {
            return;
        }

        foreach ($items as $item) {
            if ('.' === $item || '..' === $item) {
                continue;
            }

            $full = $path.'/'.$item;
            if (is_dir($full)) {
                $this->removeDirectory($full);
            } else {
                unlink($full);
            }
        }

        rmdir($path);
    }
}
