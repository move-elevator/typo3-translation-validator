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

use MoveElevator\Typo3TranslationValidator\Scanner\TcaScanner;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * TcaScannerDynamicCandidatesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class TcaScannerDynamicCandidatesTest extends TestCase
{
    private string $extPath;
    private TcaScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-tca-dyn-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Configuration/TCA', 0o775, true);
        $this->scanner = new TcaScanner();
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReportsDynamicPrefixForDanglingConcatenation(): void
    {
        $this->writePhpFile('Configuration/TCA/tx_demo.php', <<<'PHP'
<?php
return [
    'columns' => [
        'field' => [
            'label' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:value_type.' . $dynamicIndex,
        ],
    ],
];
PHP);

        $candidates = $this->scanner->scanWithCandidates('my_ext', $this->extPath)->dynamicCandidates;

        self::assertCount(1, $candidates);
        self::assertSame('value_type.', $candidates[0]->staticPrefix);
        self::assertSame('Configuration/TCA/tx_demo.php', $candidates[0]->file);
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
