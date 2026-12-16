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

use MoveElevator\Typo3TranslationValidator\Result\{ReferenceOccurrence, ScanFindings};
use MoveElevator\Typo3TranslationValidator\Service\ExtensionConfigLoader;
use MoveElevator\Typo3TranslationValidator\Utility\SourceFile;

/**
 * PhpScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class PhpScanner extends AbstractScanner implements ScanFindingsProviderInterface
{
    private const CLASSES_RELATIVE_PATH = 'Classes';

    public function __construct(
        private readonly AstTranslationExtractor $astExtractor,
        private readonly ExtensionConfigLoader $configLoader = new ExtensionConfigLoader(),
        private readonly ClassConstantIndexFactory $constantIndexFactory = new ClassConstantIndexFactory(),
    ) {}

    public function scan(string $extensionKey, string $extensionPath): array
    {
        return $this->scanWithCandidates($extensionKey, $extensionPath)->occurrences;
    }

    public function scanWithCandidates(string $extensionKey, string $extensionPath): ScanFindings
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);
        $helperMethods = $this->configLoader->loadTranslationHelperMethods($extensionPath);
        $constants = $this->constantIndexFactory->forExtension($extensionPath);

        $occurrences = [];
        $candidates = [];
        foreach ($this->findFiles($extensionRoot.'/'.self::CLASSES_RELATIVE_PATH, ['php']) as $file) {
            $content = SourceFile::read($file->getRealPath());
            if (null === $content) {
                continue;
            }
            $relativePath = $this->relativePath($extensionRoot, $file->getRealPath());
            // Besides translate() calls, labels are frequently referenced as plain
            // `LLL:EXT:` literals or `'LLL:EXT:' . self::EXT_KEY . '/…:key'`
            // concatenations inside config arrays (flash messages, registrations).
            // References and dynamic candidates come from one parse of the file.
            $findings = $this->astExtractor->extractWithDynamicPrefixes($content, $file->getRealPath(), $extensionKey, $relativePath, $helperMethods, $constants);
            array_push($occurrences, ...$findings->occurrences);
            array_push($candidates, ...$findings->dynamicCandidates);
        }

        return new ScanFindings($this->deduplicate($occurrences), $candidates);
    }

    /**
     * Drop duplicate occurrences — an ``sL('LLL:EXT:…')`` call is seen by both the
     * translation-call extractor and the loose-literal pass at the same location.
     *
     * @param list<ReferenceOccurrence> $occurrences
     *
     * @return list<ReferenceOccurrence>
     */
    private function deduplicate(array $occurrences): array
    {
        $seen = [];
        $unique = [];
        foreach ($occurrences as $occurrence) {
            $identity = $occurrence->key."\0".$occurrence->file."\0".$occurrence->line;
            if (isset($seen[$identity])) {
                continue;
            }
            $seen[$identity] = true;
            $unique[] = $occurrence;
        }

        return $unique;
    }
}
