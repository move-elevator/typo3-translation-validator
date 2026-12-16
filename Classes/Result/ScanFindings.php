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

namespace MoveElevator\Typo3TranslationValidator\Result;

/**
 * ScanFindings.
 *
 * What one scan of an extension found: the references to translation keys and
 * the keys only a runtime value completes.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class ScanFindings
{
    /**
     * @param list<ReferenceOccurrence>       $occurrences
     * @param list<DynamicReferenceCandidate> $dynamicCandidates
     */
    public function __construct(
        public array $occurrences,
        public array $dynamicCandidates,
    ) {}
}
