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
 * CompositeScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class CompositeScanner
{
    /**
     * @param iterable<ScannerInterface> $scanners injected via the `typo3_translation_validator.scanner` DI tag
     */
    public function __construct(
        private iterable $scanners,
    ) {}

    /**
     * Run every registered scanner against the extension and merge their findings.
     * A scanner that implements {@see ScanFindingsProviderInterface} gives references
     * and dynamic candidates in one pass, any other one gets its candidates from
     * {@see DynamicCandidateProviderInterface} when it implements that.
     */
    public function scanWithCandidates(string $extensionKey, string $extensionPath): ScanFindings
    {
        $occurrences = [];
        $candidates = [];
        foreach ($this->scanners as $scanner) {
            if ($scanner instanceof ScanFindingsProviderInterface) {
                $findings = $scanner->scanWithCandidates($extensionKey, $extensionPath);
                array_push($occurrences, ...$findings->occurrences);
                array_push($candidates, ...$findings->dynamicCandidates);

                continue;
            }

            array_push($occurrences, ...$scanner->scan($extensionKey, $extensionPath));
            if ($scanner instanceof DynamicCandidateProviderInterface) {
                array_push($candidates, ...$scanner->scanDynamicCandidates($extensionKey, $extensionPath));
            }
        }

        return new ScanFindings($occurrences, $candidates);
    }
}
