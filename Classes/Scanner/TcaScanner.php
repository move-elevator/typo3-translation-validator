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

namespace MoveElevator\Typo3TranslationValidator\Scanner;

use MoveElevator\Typo3TranslationValidator\Result\ScanFindings;

/**
 * TcaScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class TcaScanner extends AbstractScanner implements ScanFindingsProviderInterface
{
    private const TCA_RELATIVE_PATH = 'Configuration/TCA';

    public function __construct(
        private readonly ClassConstantIndexFactory $constantIndexFactory = new ClassConstantIndexFactory(),
    ) {}

    public function scan(string $extensionKey, string $extensionPath): array
    {
        return $this->scanWithCandidates($extensionKey, $extensionPath)->occurrences;
    }

    public function scanWithCandidates(string $extensionKey, string $extensionPath): ScanFindings
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);
        $constants = $this->constantIndexFactory->forExtension($extensionPath);

        $occurrences = [];
        $candidates = [];
        foreach ($this->readFiles($extensionRoot, self::TCA_RELATIVE_PATH, ['php']) as [$content, $relativePath]) {
            $findings = LllStringExtractor::extractFromPhp($content, $relativePath, $extensionKey, $constants);
            array_push($occurrences, ...$findings->occurrences);
            array_push($candidates, ...$findings->dynamicCandidates);
        }

        return new ScanFindings($occurrences, $candidates);
    }
}
