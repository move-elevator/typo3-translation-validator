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

use MoveElevator\Typo3TranslationValidator\Resolver\{DomainResolver, ReferenceNormalizer};
use MoveElevator\Typo3TranslationValidator\Scanner\{AstTranslationExtractor, ConfigurationScanner};
use MoveElevator\Typo3TranslationValidator\Service\ExtensionPathResolver;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * ConfigurationScannerDynamicCandidatesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ConfigurationScannerDynamicCandidatesTest extends TestCase
{
    private string $extPath;
    private ConfigurationScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-config-dyn-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Configuration', 0o775, true);
        $this->scanner = new ConfigurationScanner(new AstTranslationExtractor(new ReferenceNormalizer()), new DomainResolver(new ExtensionPathResolver()));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReportsDynamicPrefixFromPhpConcat(): void
    {
        $this->writeFile('Configuration/Services.php', <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.';
return ['title' => $ll . $widgetName];
PHP);

        $candidates = $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates;

        self::assertCount(1, $candidates);
        self::assertSame('widgets.', $candidates[0]->staticPrefix);
        self::assertSame('Configuration/Services.php', $candidates[0]->file);
    }

    public function testReportsDynamicPrefixFromYamlValue(): void
    {
        $this->writeFile('Configuration/Backend/Widgets.yaml', <<<'YAML'
widget:
  title: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.status.'
YAML);

        $candidates = $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates;

        self::assertCount(1, $candidates);
        self::assertSame('widgets.status.', $candidates[0]->staticPrefix);
        self::assertSame('Configuration/Backend/Widgets.yaml', $candidates[0]->file);
    }

    public function testReportsReferencesAndDynamicPrefixesOfConfiguredHelpersFromOneFile(): void
    {
        $this->writeFile('Configuration/TranslationValidator.yaml', "orphans:\n  translationHelperMethods:\n    - getLll\n");
        $this->writeFile('Configuration/Services.php', <<<'PHP'
<?php
final class Registry {
    public function register(string $kind): array {
        return [
            'static' => TranslateUtility::getLll('widgets.title'),
            'dynamic' => TranslateUtility::getLll('widgets.' . $kind),
        ];
    }
}
PHP);

        $findings = $this->scanner->scanWithCandidates('my_ext', $this->extPath);

        self::assertCount(1, $findings->occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.title', $findings->occurrences[0]->key);
        self::assertCount(1, $findings->dynamicCandidates);
        self::assertSame('widgets.', $findings->dynamicCandidates[0]->staticPrefix);
        self::assertSame('Configuration/Services.php', $findings->dynamicCandidates[0]->file);
    }

    private function writeFile(string $relativePath, string $content): void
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
