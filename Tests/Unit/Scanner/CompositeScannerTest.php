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

use MoveElevator\Typo3TranslationValidator\Result\ReferenceOccurrence;
use MoveElevator\Typo3TranslationValidator\Scanner\{CompositeScanner, ScannerInterface};
use PHPUnit\Framework\TestCase;

/**
 * CompositeScannerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class CompositeScannerTest extends TestCase
{
    public function testReturnsEmptyArrayWhenNoScannersAreRegistered(): void
    {
        $composite = new CompositeScanner([]);

        self::assertSame([], $composite->scanWithCandidates('my_ext', '/tmp/my_ext')->occurrences);
    }

    public function testMergesOccurrencesFromAllScanners(): void
    {
        $composite = new CompositeScanner([
            $this->stubScanner([new ReferenceOccurrence('LLL:EXT:my_ext/.../locallang.xlf:a', 'a.php', 4)]),
            $this->stubScanner([new ReferenceOccurrence('LLL:EXT:my_ext/.../locallang.xlf:b', 'b.php', 7)]),
        ]);

        $result = $composite->scanWithCandidates('my_ext', '/tmp/my_ext')->occurrences;

        self::assertCount(2, $result);
        $keys = array_map(static fn (ReferenceOccurrence $o) => $o->key, $result);
        sort($keys);
        self::assertSame(
            [
                'LLL:EXT:my_ext/.../locallang.xlf:a',
                'LLL:EXT:my_ext/.../locallang.xlf:b',
            ],
            $keys,
        );
    }

    public function testKeepsDuplicateOccurrencesForLocationTracking(): void
    {
        // CompositeScanner is now occurrence-preserving — deduplication happens
        // downstream in the command. The same key referenced from two scanners
        // is reported twice, with both source locations intact.
        $composite = new CompositeScanner([
            $this->stubScanner([new ReferenceOccurrence('LLL:EXT:my_ext/.../locallang.xlf:a', 'fluid.html', 3)]),
            $this->stubScanner([new ReferenceOccurrence('LLL:EXT:my_ext/.../locallang.xlf:a', 'tca.php', 12)]),
        ]);

        $result = $composite->scanWithCandidates('my_ext', '/tmp/my_ext')->occurrences;

        self::assertCount(2, $result);
        self::assertSame('fluid.html', $result[0]->file);
        self::assertSame('tca.php', $result[1]->file);
    }

    public function testForwardsExtensionKeyAndPathToEachScanner(): void
    {
        $scanner = $this->createMock(ScannerInterface::class);
        $scanner
            ->expects(self::once())
            ->method('scan')
            ->with('my_ext', '/tmp/my_ext')
            ->willReturn([]);

        (new CompositeScanner([$scanner]))->scanWithCandidates('my_ext', '/tmp/my_ext');
    }

    /**
     * @param list<ReferenceOccurrence> $occurrences
     */
    private function stubScanner(array $occurrences): ScannerInterface
    {
        $scanner = $this->createMock(ScannerInterface::class);
        $scanner->method('scan')->willReturn($occurrences);

        return $scanner;
    }
}
