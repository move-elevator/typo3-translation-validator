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

use MoveElevator\Typo3TranslationValidator\Resolver\{DomainResolver, ReferenceNormalizer};
use MoveElevator\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, ReferenceOccurrence};
use MoveElevator\Typo3TranslationValidator\Utility\{SourceFile, StringUtility};

use function in_array;
use function strlen;

/**
 * FluidScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class FluidScanner extends AbstractScanner implements DynamicCandidateProviderInterface
{
    private const TEMPLATE_ROOT = 'Resources/Private';
    private const TEMPLATE_EXTENSIONS = ['html', 'xhtml'];

    private const CORE_NAMESPACE = 'f';
    private const CORE_NAMESPACE_DECLARATION_PATTERNS = [
        '#xmlns:([a-z][a-z0-9]*)="http://typo3\.org/ns/TYPO3/CMS/Fluid/ViewHelpers"#i',
        '#\{namespace\s+([a-z][a-z0-9]*)\s*=\s*TYPO3\\\\+CMS\\\\+Fluid\\\\+ViewHelpers\s*\}#i',
    ];

    /** Group 1 is the ViewHelper namespace, group 2 its arguments. */
    private const ATTRIBUTE_PATTERN = '/<([a-z][a-z0-9]*):translate\b([^>]*)>/i';
    private const INLINE_PATTERN = '/\{([a-z][a-z0-9]*):translate\(([^)]*)\)/i';
    private const DOMAIN_SHORT_FORM_PATTERN = '/^([a-z0-9_]+(?:\.[a-z0-9_]+)+):([^:]+)$/';

    private const STRIP_PATTERNS = [
        '/<f:comment>.*?<\/f:comment>/si',
        '/<!--.*?-->/s',
        '/<!\[CDATA\[.*?\]\]>/s',
    ];

    public function __construct(
        private readonly ReferenceNormalizer $normalizer,
        private readonly DomainResolver $domainResolver,
    ) {}

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);

        $occurrences = [];
        foreach ($this->readTemplates($extensionRoot) as [$relativePath, $stripped]) {
            array_push(
                $occurrences,
                ...$this->extractFromAttributeSyntax($stripped, $extensionKey, $extensionRoot, $relativePath),
                ...$this->extractFromInlineSyntax($stripped, $extensionKey, $extensionRoot, $relativePath),
            );
        }

        return $occurrences;
    }

    public function scanDynamicCandidates(string $extensionKey, string $extensionPath): array
    {
        $candidates = [];
        foreach ($this->readTemplates($this->normalizeExtensionRoot($extensionPath)) as [$relativePath, $stripped]) {
            array_push(
                $candidates,
                ...$this->extractDynamicCandidatesFromAttributeSyntax($stripped, $relativePath),
                ...$this->extractDynamicCandidatesFromInlineSyntax($stripped, $relativePath),
            );
        }

        return $candidates;
    }

    /**
     * @return iterable<array{0: string, 1: string}> relative path and the content with comments and CDATA masked
     */
    private function readTemplates(string $extensionRoot): iterable
    {
        foreach ($this->findFiles($extensionRoot.'/'.self::TEMPLATE_ROOT, self::TEMPLATE_EXTENSIONS) as $file) {
            $content = SourceFile::read($file->getRealPath());
            if (null === $content) {
                continue;
            }

            yield [$this->relativePath($extensionRoot, $file->getRealPath()), $this->maskCommentsAndCdata($content)];
        }
    }

    /**
     * @return iterable<DynamicReferenceCandidate>
     */
    private function extractDynamicCandidatesFromAttributeSyntax(string $content, string $relativePath): iterable
    {
        preg_match_all(self::ATTRIBUTE_PATTERN, $content, $matches, \PREG_OFFSET_CAPTURE);

        /** @var list<array{0: string, 1: int<-1, max>}> $captures */
        $captures = $matches[2];
        foreach ($captures as [$attributeBlock, $offset]) {
            $key = $this->extractAttribute($attributeBlock, 'key') ?? $this->extractAttribute($attributeBlock, 'id');
            $prefix = $this->dynamicPrefixFromKey($key);
            if (null !== $prefix) {
                yield new DynamicReferenceCandidate($prefix, $relativePath, StringUtility::lineFromByteOffset($content, $offset));
            }
        }
    }

    /**
     * @return iterable<DynamicReferenceCandidate>
     */
    private function extractDynamicCandidatesFromInlineSyntax(string $content, string $relativePath): iterable
    {
        preg_match_all(self::INLINE_PATTERN, $content, $matches, \PREG_OFFSET_CAPTURE);

        /** @var list<array{0: string, 1: int<-1, max>}> $captures */
        $captures = $matches[2];
        foreach ($captures as [$argumentBlock, $offset]) {
            $key = $this->extractInlineArgument($argumentBlock, 'key') ?? $this->extractInlineArgument($argumentBlock, 'id');
            $prefix = $this->dynamicPrefixFromKey($key);
            if (null !== $prefix) {
                yield new DynamicReferenceCandidate($prefix, $relativePath, StringUtility::lineFromByteOffset($content, $offset));
            }
        }
    }

    /**
     * The static portion of a key before its first `{variable}` interpolation.
     * Returns `null` when the key has no interpolation, or when it starts with
     * one (no static prefix at all — nothing useful to correlate against).
     */
    private function dynamicPrefixFromKey(?string $key): ?string
    {
        if (null === $key) {
            return null;
        }
        $bracePos = strpos($key, '{');
        if (false === $bracePos || 0 === $bracePos) {
            return null;
        }

        return substr($key, 0, $bracePos);
    }

    /**
     * Replaces comment/CDATA contents with spaces while preserving newlines so
     * that byte offsets and line numbers stay valid for subsequent matching.
     */
    private function maskCommentsAndCdata(string $content): string
    {
        foreach (self::STRIP_PATTERNS as $pattern) {
            $content = preg_replace_callback(
                $pattern,
                static fn (array $match): string => preg_replace('/[^\n]/', ' ', $match[0]) ?? $match[0],
                $content,
            ) ?? $content;
        }

        return $content;
    }

    /**
     * @return iterable<ReferenceOccurrence>
     */
    private function extractFromAttributeSyntax(string $content, string $extensionKey, string $extensionRoot, string $relativePath): iterable
    {
        preg_match_all(self::ATTRIBUTE_PATTERN, $content, $matches, \PREG_OFFSET_CAPTURE);

        $coreNamespaces = $this->coreNamespaces($content);
        foreach ($matches[2] as $index => [$attributeBlock, $offset]) {
            $reference = $this->resolveReference(
                $this->extractAttribute($attributeBlock, 'key') ?? $this->extractAttribute($attributeBlock, 'id'),
                $this->extractAttribute($attributeBlock, 'extensionName'),
                $this->extractAttribute($attributeBlock, 'domain'),
                $extensionKey,
                $extensionRoot,
            );
            if (null !== $reference) {
                $namespace = $matches[1][$index][0];
                $hasDefault = $this->hasArgument($attributeBlock, 'default', '=') || $this->hasTagContent($content, $namespace, $matches[0][$index]);
                yield new ReferenceOccurrence($reference, $relativePath, StringUtility::lineFromByteOffset($content, $offset), $hasDefault, !in_array($namespace, $coreNamespaces, true));
            }
        }
    }

    /**
     * @return iterable<ReferenceOccurrence>
     */
    private function extractFromInlineSyntax(string $content, string $extensionKey, string $extensionRoot, string $relativePath): iterable
    {
        preg_match_all(self::INLINE_PATTERN, $content, $matches, \PREG_OFFSET_CAPTURE);

        $coreNamespaces = $this->coreNamespaces($content);
        foreach ($matches[2] as $index => [$argumentBlock, $offset]) {
            $reference = $this->resolveReference(
                $this->extractInlineArgument($argumentBlock, 'key') ?? $this->extractInlineArgument($argumentBlock, 'id'),
                $this->extractInlineArgument($argumentBlock, 'extensionName'),
                $this->extractInlineArgument($argumentBlock, 'domain'),
                $extensionKey,
                $extensionRoot,
            );
            if (null !== $reference) {
                yield new ReferenceOccurrence($reference, $relativePath, StringUtility::lineFromByteOffset($content, $offset), $this->hasArgument($argumentBlock, 'default', ':'), !in_array($matches[1][$index][0], $coreNamespaces, true));
            }
        }
    }

    /**
     * Detects whether a `f:translate` carries an argument by name, regardless of
     * its value — `default=""` / `default: ''` count as present. Attribute syntax
     * uses `=`, inline syntax uses `:`.
     */
    private function hasArgument(string $block, string $name, string $assignment): bool
    {
        return 1 === preg_match('/\b'.preg_quote($name, '/').'\s*'.preg_quote($assignment, '/').'/i', $block);
    }

    /**
     * `TranslateViewHelper` falls back to its child nodes when there is no
     * `default` argument, so `<f:translate key="x">List</f:translate>` carries one.
     *
     * @param array{0: string, 1: int<-1, max>} $tag the whole opening tag and its offset
     */
    private function hasTagContent(string $content, string $namespace, array $tag): bool
    {
        if (str_ends_with($tag[0], '/>')) {
            return false;
        }

        $start = $tag[1] + strlen($tag[0]);
        if (1 !== preg_match('#</'.preg_quote($namespace, '#').':translate\s*>#i', $content, $closing, \PREG_OFFSET_CAPTURE, $start)) {
            return false;
        }

        return '' !== trim(substr($content, $start, $closing[0][1] - $start));
    }

    /**
     * The prefixes the template binds to the core Fluid ViewHelpers: `f`, which
     * needs no declaration in TYPO3, and any alias declared by `xmlns:` or
     * `{namespace …}`.
     *
     * @return list<string>
     */
    private function coreNamespaces(string $content): array
    {
        $namespaces = [self::CORE_NAMESPACE];
        foreach (self::CORE_NAMESPACE_DECLARATION_PATTERNS as $pattern) {
            if (false !== preg_match_all($pattern, $content, $matches)) {
                array_push($namespaces, ...$matches[1]);
            }
        }

        return $namespaces;
    }

    private function resolveReference(
        ?string $key,
        ?string $extensionName,
        ?string $domain,
        string $extensionKey,
        string $extensionRoot,
    ): ?string {
        if (null === $key || '' === $key) {
            return null;
        }
        if (str_contains($key, '{')) {
            // Variable-driven key — dynamic, not statically resolvable
            return null;
        }

        // v14 domain syntax via explicit attribute
        if (null !== $domain && '' !== $domain) {
            return $this->domainResolver->resolveToLll($domain, $key, $extensionKey, $extensionRoot);
        }

        // v14 domain syntax via short-form key ("ext.file:key")
        if (1 === preg_match(self::DOMAIN_SHORT_FORM_PATTERN, $key, $matches)) {
            return $this->domainResolver->resolveToLll($matches[1], $matches[2], $extensionKey, $extensionRoot);
        }

        return $this->normalizer->normalize($key, $extensionName, $extensionKey);
    }

    private function extractAttribute(string $block, string $name): ?string
    {
        $pattern = '/\b'.preg_quote($name, '/').'\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i';
        if (1 !== preg_match($pattern, $block, $matches)) {
            return null;
        }

        return '' !== ($matches[1] ?? '') ? $matches[1] : ($matches[2] ?? null);
    }

    private function extractInlineArgument(string $block, string $name): ?string
    {
        // Fluid inline expressions can be nested inside quoted strings, in
        // which case the inner argument quotes are backslash-escaped — e.g.
        // `format: '{f:translate(key: \'foo\')}'`. Normalise to plain quotes
        // before matching so the regex below stays simple.
        $block = strtr($block, ['\\\'' => "'", '\\"' => '"']);

        $pattern = '/\b'.preg_quote($name, '/').'\s*:\s*(?:"([^"]*)"|\'([^\']*)\')/i';
        if (1 !== preg_match($pattern, $block, $matches)) {
            return null;
        }

        return '' !== ($matches[1] ?? '') ? $matches[1] : ($matches[2] ?? null);
    }
}
