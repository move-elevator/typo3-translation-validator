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
 * ScanFindingsProviderInterface.
 *
 * A scanner that collects references and dynamic candidates in one pass over
 * its sources, so no file is read and parsed twice. Not part of the public API:
 * custom scanners implement {@see ScannerInterface} only.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
interface ScanFindingsProviderInterface
{
    public function scanWithCandidates(string $extensionKey, string $extensionPath): ScanFindings;
}
