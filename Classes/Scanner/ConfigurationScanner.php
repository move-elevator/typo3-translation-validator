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

use MoveElevator\Typo3TranslationValidator\Resolver\DomainResolver;
use MoveElevator\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, ReferenceOccurrence, ScanFindings};
use MoveElevator\Typo3TranslationValidator\Service\ExtensionConfigLoader;
use MoveElevator\Typo3TranslationValidator\Utility\{SourceFile, SourceFinder, StringUtility};

/**
 * ConfigurationScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ConfigurationScanner extends AbstractScanner implements ScanFindingsProviderInterface
{
    private const CONFIGURATION_DIR = 'Configuration';
    private const EXCLUDED_DIRS = ['TCA'];
    private const ROOT_PHP_FILES = ['ext_localconf.php', 'ext_tables.php'];
    private const BACKEND_MODULES_FILE = 'Configuration/Backend/Modules.php';
    private const MODULE_LABELS_PATTERN = '/[\'"]labels[\'"]\s*=>\s*([\'"])(.+?)\1/';
    private const WHOLE_LABEL_FILE_PATTERN = '#^LLL:EXT:[\w\-./]+\.(?:xlf|xliff)$#';

    /** The keys TYPO3's `BaseModule` reads from a module's label file or domain. */
    private const MODULE_FILE_KEYS = ['mlang_tabs_tab', 'mlang_labels_tabdescr', 'mlang_labels_tablabel'];
    private const MODULE_DOMAIN_KEYS = ['title', 'description', 'short_description'];

    public function __construct(
        private readonly AstTranslationExtractor $astExtractor,
        private readonly DomainResolver $domainResolver,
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
        foreach ($this->collectFiles($extensionRoot) as $absolutePath) {
            $findings = $this->scanFile($absolutePath, $extensionRoot, $extensionKey, $helperMethods, $constants);
            array_push($occurrences, ...$findings->occurrences);
            array_push($candidates, ...$findings->dynamicCandidates);
        }

        return new ScanFindings($occurrences, $candidates);
    }

    /**
     * @param list<string> $helperMethods
     */
    private function scanFile(string $absolutePath, string $extensionRoot, string $extensionKey, array $helperMethods, ClassConstantIndex $constants): ScanFindings
    {
        $content = SourceFile::read($absolutePath);
        if (null === $content) {
            return new ScanFindings([], []);
        }

        $relativePath = $this->relativePath($extensionRoot, $absolutePath);

        if (str_ends_with($absolutePath, '.yaml') || str_ends_with($absolutePath, '.yml')) {
            return $this->scanYaml($content, $relativePath);
        }

        return $this->scanPhp($content, $absolutePath, $relativePath, $extensionRoot, $extensionKey, $helperMethods, $constants);
    }

    private function scanYaml(string $content, string $relativePath): ScanFindings
    {
        $occurrences = [];
        foreach (LllStringExtractor::extractFromYaml($content) as [$key, $line]) {
            $occurrences[] = new ReferenceOccurrence($key, $relativePath, $line);
        }
        $candidates = [];
        foreach (LllStringExtractor::extractDynamicPrefixesFromYaml($content) as [$prefix, $line]) {
            $candidates[] = new DynamicReferenceCandidate($prefix, $relativePath, $line);
        }

        return new ScanFindings($occurrences, $candidates);
    }

    /**
     * LLL literals via AST (covers array configs like Backend/Modules.php)
     * including `'LLL:EXT:' . Configuration::EXT_KEY . '/…:key'` concatenations
     * common in DI config (Configuration/Services.php). With translation helpers
     * like `TranslateUtility::getLll('key')` configured, the same parse also feeds
     * their detection.
     *
     * @param list<string> $helperMethods
     */
    private function scanPhp(string $content, string $absolutePath, string $relativePath, string $extensionRoot, string $extensionKey, array $helperMethods, ClassConstantIndex $constants): ScanFindings
    {
        $findings = [] === $helperMethods
            ? LllStringExtractor::extractFromPhp($content, $relativePath, $extensionKey, $constants)
            : $this->astExtractor->extractWithDynamicPrefixes($content, $absolutePath, $extensionKey, $relativePath, $helperMethods, $constants);

        if (self::BACKEND_MODULES_FILE !== $relativePath) {
            return $findings;
        }

        return new ScanFindings(
            array_merge($findings->occurrences, $this->moduleLabelKeys($content, $extensionKey, $extensionRoot, $relativePath)),
            $findings->dynamicCandidates,
        );
    }

    /**
     * A module's `labels` names a whole label file or domain, from which TYPO3
     * reads a fixed set of keys. Emitted as references so they count as used, but
     * flagged like a fallback: a module needs only some of them, so an undefined
     * one is no missing reference.
     *
     * @return list<ReferenceOccurrence>
     */
    private function moduleLabelKeys(string $content, string $extensionKey, string $extensionRoot, string $relativePath): array
    {
        preg_match_all(self::MODULE_LABELS_PATTERN, $content, $matches, \PREG_OFFSET_CAPTURE);

        $keys = [];
        foreach ($matches[2] as [$value, $offset]) {
            array_push($keys, ...$this->keysOfLabels($value, StringUtility::lineFromByteOffset($content, $offset), $extensionKey, $extensionRoot, $relativePath));
        }

        return $keys;
    }

    /**
     * @return list<ReferenceOccurrence>
     */
    private function keysOfLabels(string $value, int $line, string $extensionKey, string $extensionRoot, string $relativePath): array
    {
        $references = 1 === preg_match(self::WHOLE_LABEL_FILE_PATTERN, $value)
            ? array_map(static fn (string $key): string => $value.':'.$key, self::MODULE_FILE_KEYS)
            : array_filter(array_map(
                fn (string $key): ?string => $this->domainResolver->resolveToLll($value, $key, $extensionKey, $extensionRoot),
                self::MODULE_DOMAIN_KEYS,
            ), static fn (?string $reference): bool => null !== $reference);

        return array_values(array_map(
            static fn (?string $reference): ReferenceOccurrence => new ReferenceOccurrence((string) $reference, $relativePath, $line, true),
            $references,
        ));
    }

    /**
     * @return iterable<string> absolute file paths
     */
    private function collectFiles(string $extensionRoot): iterable
    {
        $configDir = $extensionRoot.'/'.self::CONFIGURATION_DIR;
        if (is_dir($configDir)) {
            $finder = SourceFinder::files($configDir)
                ->exclude(self::EXCLUDED_DIRS)
                ->name(['*.php', '*.yaml', '*.yml']);

            foreach ($finder as $file) {
                yield $file->getRealPath();
            }
        }

        foreach (self::ROOT_PHP_FILES as $name) {
            $path = $extensionRoot.'/'.$name;
            if (is_file($path)) {
                yield $path;
            }
        }
    }
}
