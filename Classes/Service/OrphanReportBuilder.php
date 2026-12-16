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

namespace MoveElevator\Typo3TranslationValidator\Service;

use MoveElevator\Typo3TranslationValidator\Detector\{DynamicCandidateMatcher, LiteralHintMatcher, MissingReferenceDetector, OrphanDetector};
use MoveElevator\Typo3TranslationValidator\Result\{ExtensionScan, OrphanReport, ReferenceOccurrence, ReportStats};
use MoveElevator\Typo3TranslationValidator\Scanner\CompositeScanner;
use MoveElevator\Typo3TranslationValidator\Utility\LllPath;

use function count;
use function strlen;

/**
 * OrphanReportBuilder.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class OrphanReportBuilder
{
    public function __construct(
        private DefinedKeyCollector $definedKeyCollector,
        private CompositeScanner $scanner,
        private OrphanDetector $orphanDetector,
        private DynamicCandidateMatcher $dynamicCandidateMatcher,
        private LiteralHintMatcher $literalHintMatcher,
        private MissingReferenceDetector $missingDetector,
        private ExtensionConfigLoader $configLoader,
    ) {}

    /**
     * Compare each extension's XLIFF catalog against the references the sources
     * actually contain.
     *
     * Runs in two phases on purpose. A key defined in extension A and used only
     * from extension B is not unused — but scanning A alone cannot know that,
     * so per-extension detection reported it as an orphan. Every extension of
     * the run is therefore scanned first, and orphan detection then compares
     * against the references collected across all of them.
     *
     * Missing-reference detection stays per-extension: it only considers
     * references to the extension being scanned, and its file paths are
     * relative to that extension's root.
     *
     * @param array<string, string> $extensions extension key => absolute extension path
     *
     * @return list<OrphanReport> in the order the extensions were given
     */
    public function buildAll(array $extensions, bool $includeMissing): array
    {
        $scans = [];
        foreach ($extensions as $extensionKey => $extensionPath) {
            $scans[] = $this->scan($extensionKey, $extensionPath, $includeMissing);
        }

        $referencedAcrossRun = $this->referencedAcrossRun($scans);

        $reports = [];
        foreach ($scans as $scan) {
            $orphans = $this->orphanDetector->detect($scan->definedKeys, $referencedAcrossRun, $scan->suppressions);
            $orphans = $this->dynamicCandidateMatcher->annotate($orphans, $scan->dynamicCandidates);
            $orphans = $this->literalHintMatcher->annotate($orphans, $extensions[$scan->extensionKey]);

            $reports[] = new OrphanReport(
                extensionKey: $scan->extensionKey,
                totalDefined: count($scan->definedKeys),
                totalReferenced: count($scan->referencedKeys),
                orphans: $orphans,
                missingReferences: $scan->missingReferences,
                stats: $scan->stats,
                pathPrefix: $scan->pathPrefix,
            );
        }

        return $reports;
    }

    private function scan(string $extensionKey, string $extensionPath, bool $includeMissing): ExtensionScan
    {
        $startNs = hrtime(true);

        $definedKeys = $this->definedKeyCollector->collect($extensionKey, $extensionPath);
        $findings = $this->scanner->scanWithCandidates($extensionKey, $extensionPath);
        $occurrences = $findings->occurrences;
        $referencedKeys = array_values(array_unique(array_map(static fn (ReferenceOccurrence $occurrence): string => $occurrence->key, $occurrences)));
        $suppressions = $this->configLoader->loadSuppressions($extensionPath);

        $missing = $includeMissing
            ? $this->missingDetector->detect(
                $extensionKey,
                $definedKeys,
                $occurrences,
                $suppressions,
                $this->configLoader->loadIgnorePaths($extensionPath),
            )
            : [];

        return new ExtensionScan(
            extensionKey: $extensionKey,
            definedKeys: $definedKeys,
            referencedKeys: $referencedKeys,
            missingReferences: $missing,
            suppressions: $suppressions,
            stats: new ReportStats(
                durationMs: (int) round((hrtime(true) - $startNs) / 1_000_000),
                xliffFileCount: $this->countDistinctXliffFiles($definedKeys),
                referenceSourceFileCount: $this->countDistinctSourceFiles($occurrences),
            ),
            pathPrefix: self::workspaceRelativePrefix($extensionPath),
            dynamicCandidates: $findings->dynamicCandidates,
        );
    }

    /**
     * @param list<ExtensionScan> $scans
     *
     * @return list<string>
     */
    private function referencedAcrossRun(array $scans): array
    {
        $referenced = [];
        foreach ($scans as $scan) {
            foreach ($scan->referencedKeys as $key) {
                $referenced[$key] = true;
            }
        }

        return array_keys($referenced);
    }

    /**
     * GitHub Actions resolves annotation paths against the workspace root, not
     * against the scanned extension — so `packages/my_ext/` has to be prepended
     * for the annotation to attach to a file. Returns `''` when the extension
     * *is* the working directory or sits outside it (a globally installed
     * package), in which case an extension-relative path is the best available
     * answer.
     */
    private static function workspaceRelativePrefix(string $extensionPath): string
    {
        $workingDirectory = getcwd();
        if (false === $workingDirectory) {
            return '';
        }

        $real = realpath($extensionPath);
        $root = false !== $real ? $real : rtrim($extensionPath, '/');
        $workingDirectory = rtrim($workingDirectory, '/');

        if (!str_starts_with($root, $workingDirectory.'/')) {
            return '';
        }

        return substr($root, strlen($workingDirectory) + 1).'/';
    }

    /**
     * @param list<string> $definedKeys
     */
    private function countDistinctXliffFiles(array $definedKeys): int
    {
        $files = [];
        foreach ($definedKeys as $key) {
            [$file] = LllPath::split($key);
            if ('' !== $file) {
                $files[$file] = true;
            }
        }

        return count($files);
    }

    /**
     * @param list<ReferenceOccurrence> $occurrences
     */
    private function countDistinctSourceFiles(array $occurrences): int
    {
        $files = [];
        foreach ($occurrences as $occurrence) {
            $files[$occurrence->file] = true;
        }

        return count($files);
    }
}
