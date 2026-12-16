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

use MoveElevator\Typo3TranslationValidator\Utility\StringUtility;
use PhpParser\{Error, NodeTraverser, ParserFactory};

use function strlen;

/**
 * LllStringExtractor.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class LllStringExtractor
{
    private const YAML_PATTERN = '/(LLL:EXT:[^\s\'"#]+)/';

    /**
     * Anchored on the `…<file>.xlf:<key>` shape so the match terminates at the
     * first character that cannot belong to a reference (quote, ``<``, ``)``,
     * whitespace, …). Works uniformly across TypoScript, XML/FlexForm, JS and
     * JSON without needing format-specific delimiter handling. Whole-file
     * references (no ``:key`` suffix) are intentionally not matched. A key
     * followed by ``%`` is a format string (``kind.%s``) and does not match,
     * it is a dynamic prefix instead.
     */
    private const REFERENCE_PATTERN = '#LLL:EXT:[\w\-./]+\.(?:xlf|xliff):[\w.\-]++(?!%)#';

    private function __construct() {}

    /**
     * Resolve the classic TCA pattern where a label prefix lives in a
     * file-scope variable:
     *
     *     $ll = 'LLL:EXT:my_ext/.../locallang_db.xlf:';
     *     'title' => $ll . 'tx_demo';
     *
     * Returns the resolved literal `LLL:EXT:my_ext/.../locallang_db.xlf:tx_demo`
     * with the line number of the concat expression (not the assignment).
     *
     * Falls back to a quiet empty iterable for unparseable PHP.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function extractFromPhpResolvingConcats(string $content, ?string $extensionKey = null, ?ClassConstantIndex $constants = null): iterable
    {
        try {
            $ast = (new ParserFactory())->createForHostVersion()->parse($content);
        } catch (Error) {
            return;
        }

        if (null === $ast) {
            return;
        }

        $visitor = new LllConcatVisitor($extensionKey, $constants);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        yield from self::filterLllCandidates($visitor->getCandidates());
    }

    /**
     * Reduce raw {@see LllConcatVisitor} candidates to keyed ``LLL:EXT:``
     * references. Public so callers that own the AST traversal themselves — see
     * {@see AstTranslationExtractor::extractWithDynamicPrefixes()} — can reuse
     * the same filter instead of re-parsing the file.
     *
     * @param iterable<array{0: string, 1: int}> $candidates
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function filterLllCandidates(iterable $candidates): iterable
    {
        foreach ($candidates as [$value, $line]) {
            foreach (self::extractEmbeddedReferences($value) as $reference) {
                if (self::isConcatArtifact($reference)) {
                    continue;
                }
                yield [$reference, $line];
            }
        }
    }

    /**
     * Like {@see extractFromPhpResolvingConcats()} but yields the key prefixes
     * a runtime value completes instead, see {@see dynamicPrefixesOf()}:
     * `'history.record.' . $actiontype`, `'…xlf:status_' . $status` or
     * `sprintf('…xlf:kind.%s', $kind)`. Whole-file references (no key at all)
     * are not dynamic prefixes and are not yielded.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function extractDynamicPrefixesFromPhpResolvingConcats(string $content, ?string $extensionKey = null, ?ClassConstantIndex $constants = null): iterable
    {
        try {
            $ast = (new ParserFactory())->createForHostVersion()->parse($content);
        } catch (Error) {
            return;
        }

        if (null === $ast) {
            return;
        }

        $visitor = new LllConcatVisitor($extensionKey, $constants);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        yield from self::dynamicPrefixesOf($visitor);
    }

    /**
     * The key prefixes a finished {@see LllConcatVisitor} run leaves for a
     * runtime value to complete: dangling literals and the leading literal of
     * every chain with a runtime operand. Public so callers that own the AST
     * traversal can reuse it, like {@see filterLllCandidates()}.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function dynamicPrefixesOf(LllConcatVisitor $visitor): iterable
    {
        $seen = [];
        foreach ($visitor->getCandidates() as [$value, $line]) {
            $prefix = self::dynamicPrefix($value);
            if (null !== $prefix) {
                $seen[$prefix] = true;
                yield [$prefix, $line];
            }
        }

        foreach ($visitor->getUnresolvedLeadingValues() as [$value, $line]) {
            $prefix = self::dynamicPrefix($value, false);
            // `$ll . $x` leads with the variable whose own assignment literal was reported above
            if (null !== $prefix && !isset($seen[$prefix])) {
                yield [$prefix, $line];
            }
        }
    }

    /**
     * Yield `[$lllString, $line]` pairs found in a raw YAML source. Comments
     * (`# ...`) are stripped before matching so commented-out references stay
     * out of the report.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function extractFromYaml(string $content): iterable
    {
        $stripped = self::stripYamlComments($content);
        preg_match_all(self::YAML_PATTERN, $stripped, $matches, \PREG_OFFSET_CAPTURE);
        /** @var list<array{0: non-falsy-string, 1: int<-1, max>}> $captures */
        $captures = $matches[1];
        foreach ($captures as [$value, $offset]) {
            if (self::isConcatArtifact($value)) {
                continue;
            }
            yield [$value, StringUtility::lineFromByteOffset($stripped, $offset)];
        }
    }

    /**
     * Like {@see extractFromYaml()} but yields the key prefixes a runtime value
     * completes (dangling `.`, text before a `%` placeholder) — see
     * {@see extractDynamicPrefixesFromPhpResolvingConcats()}.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function extractDynamicPrefixesFromYaml(string $content): iterable
    {
        $stripped = self::stripYamlComments($content);
        preg_match_all(self::YAML_PATTERN, $stripped, $matches, \PREG_OFFSET_CAPTURE);
        /** @var list<array{0: non-falsy-string, 1: int<-1, max>}> $captures */
        $captures = $matches[1];
        foreach ($captures as [$value, $offset]) {
            $prefix = self::dynamicPrefix($value);
            if (null !== $prefix) {
                yield [$prefix, StringUtility::lineFromByteOffset($stripped, $offset)];
            }
        }
    }

    /**
     * Yield `[$lllString, $line]` pairs found in arbitrary text content
     * (TypoScript, FlexForm XML, JavaScript, JSON …). Only keyed references
     * matching {@see REFERENCE_PATTERN} are returned.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public static function extractReferences(string $content): iterable
    {
        preg_match_all(self::REFERENCE_PATTERN, $content, $matches, \PREG_OFFSET_CAPTURE);
        /** @var list<array{0: non-falsy-string, 1: int<-1, max>}> $captures */
        $captures = $matches[0];
        foreach ($captures as [$value, $offset]) {
            yield [$value, StringUtility::lineFromByteOffset($content, $offset)];
        }
    }

    /**
     * A candidate may be a single multi-line TCA `showitem` string carrying
     * several `--div--;LLL:EXT:…:key,` / `--palette--;LLL:EXT:…:key;name,`
     * groups. Extract every embedded `LLL:EXT:…:key` reference, ignoring
     * marker prefixes and trailing comma-separated fields.
     *
     * @return list<string>
     */
    private static function extractEmbeddedReferences(string $value): array
    {
        preg_match_all(self::REFERENCE_PATTERN, $value, $matches);

        return $matches[0];
    }

    private static function isConcatArtifact(string $value): bool
    {
        $keyPart = self::keyPartAfterFile($value);

        // A valid per-key reference has the form `LLL:EXT:<path>.xlf:<key>`.
        // Anything without a key after `.xlf`/`.xliff` is either a whole-file
        // reference (e.g. backend module `labels`) or a string-concat artefact —
        // both irrelevant to missing-reference detection.
        if (null === $keyPart) {
            return true;
        }

        // `%` only reaches this point from YAML, where the reference pattern is not used
        return str_ends_with($keyPart, '.') || str_contains($keyPart, '%');
    }

    /**
     * The static key prefix of a value a runtime variable was meant to
     * complete: a key ending in a dangling `.`, or the text before a `%`
     * format placeholder. Chain-leading values (`$requireDanglingDot` false)
     * are prefixes whatever their last character, as the runtime operand
     * follows. Returns `null` for whole-file references (no key at all) and for
     * complete, resolvable values.
     */
    private static function dynamicPrefix(string $value, bool $requireDanglingDot = true): ?string
    {
        $keyPart = self::keyPartAfterFile($value);
        if (null === $keyPart) {
            return null;
        }

        $placeholder = strpos($keyPart, '%');
        if (false !== $placeholder) {
            $keyPart = substr($keyPart, 0, $placeholder);
        } elseif ($requireDanglingDot && !str_ends_with($keyPart, '.')) {
            return null;
        }

        return '' === $keyPart ? null : $keyPart;
    }

    /**
     * The portion of an `LLL:EXT:…` value after `.xlf:`/`.xliff:`, or `null`
     * when the value has no such key suffix at all (whole-file reference).
     */
    private static function keyPartAfterFile(string $value): ?string
    {
        if (1 !== preg_match('/\.(?:xlf|xliff):(.+)$/', $value, $matches)) {
            return null;
        }

        return $matches[1];
    }

    /**
     * Replace `#`-comment runs with spaces (preserving newlines, so line
     * numbers stay stable) so the regex does not pick up commented-out
     * references.
     */
    private static function stripYamlComments(string $content): string
    {
        return preg_replace_callback(
            '/#[^\n]*/',
            static fn (array $match): string => str_repeat(' ', strlen($match[0])),
            $content,
        ) ?? $content;
    }
}
