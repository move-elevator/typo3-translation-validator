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
use MoveElevator\Typo3TranslationValidator\Scanner\FluidScanner;
use MoveElevator\Typo3TranslationValidator\Service\ExtensionPathResolver;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * FluidScannerDynamicCandidatesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class FluidScannerDynamicCandidatesTest extends TestCase
{
    private string $extPath;
    private FluidScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-fluid-dyn-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Resources/Private/Templates', 0o775, true);
        $this->scanner = new FluidScanner(
            new ReferenceNormalizer(),
            new DomainResolver(new ExtensionPathResolver()),
        );
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReportsStaticPrefixForVariableInterpolatedAttributeKey(): void
    {
        $this->writeTemplate('Templates/Dynamic.html', <<<'HTML'
<f:translate key="comment.actions.{status}.title" />
HTML);

        $candidates = $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates;

        self::assertCount(1, $candidates);
        self::assertSame('comment.actions.', $candidates[0]->staticPrefix);
        self::assertSame('Resources/Private/Templates/Dynamic.html', $candidates[0]->file);
    }

    public function testReportsStaticPrefixForVariableInterpolatedInlineKey(): void
    {
        $this->writeTemplate('Templates/DynamicInline.html', <<<'HTML'
<p>{f:translate(key: 'comment.actions.{status}.title')}</p>
HTML);

        $candidates = $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates;

        self::assertCount(1, $candidates);
        self::assertSame('comment.actions.', $candidates[0]->staticPrefix);
    }

    public function testIgnoresPureVariableKeyWithNoStaticPrefix(): void
    {
        $this->writeTemplate('Templates/NoPrefix.html', <<<'HTML'
<f:translate key="{dynamicKey}" />
HTML);

        self::assertSame([], $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates);
    }

    public function testReportsReferencesAndCandidatesFromOneTemplatePass(): void
    {
        $this->writeTemplate('Templates/Both.html', <<<'HTML'
<f:translate key="LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:static.key" />
<f:translate key="comment.actions.{status}.title" />
HTML);

        $findings = $this->scanner->scanWithCandidates('my_ext', $this->extPath);

        $plain = $this->scanner->scan('my_ext', $this->extPath);
        self::assertSame(
            array_map(static fn ($o) => [$o->key, $o->file, $o->line], $plain),
            array_map(static fn ($o) => [$o->key, $o->file, $o->line], $findings->occurrences),
        );
        self::assertCount(1, $findings->occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:static.key', $findings->occurrences[0]->key);
        self::assertCount(1, $findings->dynamicCandidates);
    }

    private function writeTemplate(string $relativePath, string $content): void
    {
        $absolute = $this->extPath.'/Resources/Private/'.$relativePath;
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
