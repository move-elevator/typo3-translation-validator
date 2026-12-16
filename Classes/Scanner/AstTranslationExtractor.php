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

use MoveElevator\Typo3TranslationValidator\Resolver\ReferenceNormalizer;
use MoveElevator\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, ReferenceOccurrence, ScanFindings};
use PhpParser\{Error, NodeTraverser, Parser, ParserFactory};
use PhpParser\Node\Stmt;
use Psr\Log\{LoggerInterface, NullLogger};

use function sprintf;

/**
 * AstTranslationExtractor.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class AstTranslationExtractor
{
    private Parser $parser;

    public function __construct(
        private ReferenceNormalizer $normalizer,
        private LoggerInterface $logger = new NullLogger(),
    ) {
        $this->parser = (new ParserFactory())->createForHostVersion();
    }

    /**
     * @param list<string> $helperMethods method names recognised as translation helpers
     *
     * @return list<ReferenceOccurrence>
     */
    public function extract(string $content, string $filePath, string $extensionKey, string $relativePath, array $helperMethods): array
    {
        $ast = $this->parse($content, $filePath);
        if (null === $ast) {
            return [];
        }

        $visitor = new PhpTranslationVisitor($this->normalizer, $extensionKey, $relativePath, $helperMethods);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        return $visitor->getOccurrences();
    }

    /**
     * Like {@see extract()} but additionally collects the loose ``LLL:EXT:``
     * literals and concatenations that {@see LllConcatVisitor} resolves, and the
     * key prefixes that a runtime value completes.
     *
     * Parsing dominates the scan (php-parser accounts for ~90% of it), so both
     * visitors run against a single AST and give references and dynamic
     * candidates together. Neither visitor mutates nodes, which makes stacking
     * them on one traverser equivalent to separate traversals.
     *
     * @param list<string> $helperMethods method names recognised as translation helpers
     */
    public function extractWithDynamicPrefixes(
        string $content,
        string $filePath,
        string $extensionKey,
        string $relativePath,
        array $helperMethods,
        ?ClassConstantIndex $constants = null,
    ): ScanFindings {
        $ast = $this->parse($content, $filePath);
        if (null === $ast) {
            return new ScanFindings([], []);
        }

        $translations = new PhpTranslationVisitor($this->normalizer, $extensionKey, $relativePath, $helperMethods);
        $literals = new LllConcatVisitor($extensionKey, $constants);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($translations);
        $traverser->addVisitor($literals);
        $traverser->traverse($ast);

        $occurrences = $translations->getOccurrences();
        foreach (LllStringExtractor::filterLllCandidates($literals->getCandidates()) as [$key, $line]) {
            $occurrences[] = new ReferenceOccurrence($key, $relativePath, $line);
        }

        $candidates = [];
        foreach ([...$translations->getDynamicPrefixes(), ...LllStringExtractor::dynamicPrefixesOf($literals)] as [$prefix, $line]) {
            $candidates[] = new DynamicReferenceCandidate($prefix, $relativePath, $line);
        }

        return new ScanFindings($occurrences, $candidates);
    }

    /**
     * @return array<Stmt>|null null when the file does not parse (logged)
     */
    private function parse(string $content, string $filePath): ?array
    {
        try {
            return $this->parser->parse($content);
        } catch (Error $error) {
            $this->logger->notice(sprintf('Skipping unparsable PHP file %s: %s', $filePath, $error->getMessage()));

            return null;
        }
    }
}
