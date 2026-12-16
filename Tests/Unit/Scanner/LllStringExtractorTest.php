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

namespace MoveElevator\Typo3TranslationValidator\Tests\Unit\Scanner;

use MoveElevator\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, ReferenceOccurrence};
use MoveElevator\Typo3TranslationValidator\Scanner\{ClassConstantIndex, LllStringExtractor};
use PHPUnit\Framework\TestCase;

/**
 * LllStringExtractorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class LllStringExtractorTest extends TestCase
{
    public function testExtractsLllStringsFromPhpLiterals(): void
    {
        $php = <<<'PHP'
<?php
return [
    'title' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:foo',
    'desc'  => 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:bar',
];
PHP;

        $found = $this->toArray($this->references($php));

        self::assertCount(2, $found);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:foo', $found[0][0]);
        self::assertSame(3, $found[0][1]);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:bar', $found[1][0]);
        self::assertSame(4, $found[1][1]);
    }

    public function testIgnoresLllStringsInPhpComments(): void
    {
        $php = <<<'PHP'
<?php
// LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:in_line_comment
/* LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:in_block_comment */
return 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real';
PHP;

        $found = $this->toArray($this->references($php));

        self::assertCount(1, $found);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real', $found[0][0]);
    }

    public function testSkipsEmptyKeyAndPartialKeyArtifactsInPhp(): void
    {
        // String-concatenation produces literal prefixes ending in ':' or '.'
        // that must NOT be reported as missing references with empty keys.
        $php = <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
$base = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_be.xlf:plugin.';
$valid = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:foo';
PHP;

        $found = $this->toArray($this->references($php));

        self::assertCount(1, $found);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:foo', $found[0][0]);
    }

    public function testExtractsReferenceEmbeddedAfterTcaDivMarker(): void
    {
        // TCA `showitem` strings combine the `--div--;` marker with the label
        // reference in one literal, followed by more comma-separated fields.
        $php = <<<'PHP'
<?php
return [
    'showitem' => '--div--;LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:tabs.access, sys_language_uid',
];
PHP;

        $found = $this->toArray($this->references($php));

        self::assertCount(1, $found);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:tabs.access', $found[0][0]);
    }

    public function testExtractsReferenceEmbeddedAfterTcaPaletteMarker(): void
    {
        $php = <<<'PHP'
<?php
return [
    'showitem' => '--palette--;;LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:palette1',
];
PHP;

        $found = $this->toArray($this->references($php));

        self::assertCount(1, $found);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:palette1', $found[0][0]);
    }

    public function testExtractsAllReferencesFromMultilineShowitemStringWithMultipleDivMarkers(): void
    {
        // Real-world TCA `showitem` values are a single string spanning many
        // lines, with several `--div--;LLL:EXT:…:key,` / `--palette--;LLL:EXT:…:key;name,`
        // groups. Every reference in that one literal must be found, not just the first.
        $php = <<<'PHP'
<?php
return [
    'showitem' => '
        --div--;LLL:EXT:bootstrap_package/Resources/Private/Language/Backend.xlf:general,
            --palette--;LLL:EXT:bootstrap_package/Resources/Private/Language/Backend.xlf:palette.general;general,
        --div--;LLL:EXT:bootstrap_package/Resources/Private/Language/Backend.xlf:carousel.options,
            pi_flexform;LLL:EXT:bootstrap_package/Resources/Private/Language/Backend.xlf:advanced,
    ',
];
PHP;

        $keys = array_column($this->toArray($this->references($php)), 0);
        sort($keys);

        self::assertSame(
            [
                'LLL:EXT:bootstrap_package/Resources/Private/Language/Backend.xlf:advanced',
                'LLL:EXT:bootstrap_package/Resources/Private/Language/Backend.xlf:carousel.options',
                'LLL:EXT:bootstrap_package/Resources/Private/Language/Backend.xlf:general',
                'LLL:EXT:bootstrap_package/Resources/Private/Language/Backend.xlf:palette.general',
            ],
            $keys,
        );
    }

    public function testExtractsLllStringsFromYamlValues(): void
    {
        $yaml = <<<'YAML'
widgets:
  status:
    title: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.status.title'
    description: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.status.description'
YAML;

        $found = $this->toArray(LllStringExtractor::extractFromYaml($yaml));

        self::assertCount(2, $found);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.status.title', $found[0][0]);
        self::assertSame(3, $found[0][1]);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.status.description', $found[1][0]);
        self::assertSame(4, $found[1][1]);
    }

    public function testIgnoresLllStringsInYamlComments(): void
    {
        $yaml = <<<'YAML'
# LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:commented_out
widget:
  title: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real'  # LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:trailing_comment
YAML;

        $found = $this->toArray(LllStringExtractor::extractFromYaml($yaml));

        self::assertCount(1, $found);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real', $found[0][0]);
    }

    public function testSkipsEmptyKeyArtifactsInYaml(): void
    {
        $yaml = <<<'YAML'
prefix: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:'
real:   'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key'
YAML;

        $found = $this->toArray(LllStringExtractor::extractFromYaml($yaml));

        self::assertCount(1, $found);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key', $found[0][0]);
    }

    public function testSkipsWholeFileReferenceWithoutKeySuffix(): void
    {
        // TYPO3 v14 backend modules use whole-file references for `labels`
        // (e.g. mlang_* keys are loaded from the file). These have no `:key`
        // suffix and must not be reported as missing references.
        $php = <<<'PHP'
<?php
return [
    'labels' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf',
    'title'  => 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real',
];
PHP;

        $found = $this->toArray($this->references($php));

        self::assertCount(1, $found);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real', $found[0][0]);
    }

    public function testHandlesYamlWithoutQuotes(): void
    {
        $yaml = <<<'YAML'
label: LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:unquoted
YAML;

        $found = $this->toArray(LllStringExtractor::extractFromYaml($yaml));

        self::assertCount(1, $found);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:unquoted', $found[0][0]);
    }

    public function testResolvesSimpleLlPrefixVariableConcat(): void
    {
        $php = <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:';
return [
    'ctrl' => [
        'title' => $ll . 'tx_demo',
        'descr' => $ll . 'tx_demo.descr',
    ],
];
PHP;

        $keys = array_column($this->toArray($this->references($php)), 0);
        sort($keys);
        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:tx_demo',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:tx_demo.descr',
            ],
            $keys,
        );
    }

    public function testResolvesMultipleVariablesInSameFile(): void
    {
        $php = <<<'PHP'
<?php
$db = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:';
$mod = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:';
return [
    'title' => $db . 'one',
    'label' => $mod . 'two',
];
PHP;

        $keys = array_column($this->toArray($this->references($php)), 0);
        sort($keys);
        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:one',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:two',
            ],
            $keys,
        );
    }

    public function testCollectsDirectLllLiteralsAlongsideConcats(): void
    {
        $php = <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:';
return [
    'a' => $ll . 'from_concat',
    'b' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:direct',
];
PHP;

        $keys = array_column($this->toArray($this->references($php)), 0);
        sort($keys);
        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:direct',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:from_concat',
            ],
            $keys,
        );
    }

    public function testSkipsConcatWhenVariableIsReassigned(): void
    {
        // Multiple assignments mean we cannot statically determine which value
        // applies at the use site — bail out for that variable.
        $php = <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/other.xlf:';
return ['x' => $ll . 'key'];
PHP;

        // Only the two literal prefixes are emitted (which then get filtered by the
        // concat-artifact rule since they have no key after `.xlf:`).
        self::assertSame([], $this->toArray($this->references($php)));
    }

    public function testSkipsConcatWhenVariableRhsIsNotLiteral(): void
    {
        $php = <<<'PHP'
<?php
$ll = sprintf('LLL:EXT:%s/Resources/Private/Language/locallang.xlf:', 'my_ext');
return ['x' => $ll . 'key'];
PHP;

        self::assertSame([], $this->toArray($this->references($php)));
    }

    public function testSkipsConcatWhenAppendedKeyIsNotLiteral(): void
    {
        $php = <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
return ['x' => $ll . $dynamic];
PHP;

        self::assertSame([], $this->toArray($this->references($php)));
    }

    public function testStillFiltersConcatArtifactsAfterResolution(): void
    {
        $php = <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
return [
    'partial' => $ll . 'plugin.',
    'real'    => $ll . 'real_key',
];
PHP;

        $keys = array_column($this->toArray($this->references($php)), 0);
        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real_key'],
            $keys,
        );
    }

    public function testReportsLineNumberOfConcatExpressionNotAssignment(): void
    {
        $php = <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:';


return [
    'title' => $ll . 'tx_demo',
];
PHP;

        $found = $this->toArray($this->references($php));
        self::assertCount(1, $found);
        // Concat expression is on line 6 — line tracking should reflect the *use* site.
        self::assertSame(6, $found[0][1]);
    }

    public function testResolvesConcatWithClassConstantUsingExtensionKey(): void
    {
        // The pervasive TYPO3 idiom: 'LLL:EXT:' . self::EXT_KEY . '/…:key'.
        // The middle operand is a class constant the parser cannot evaluate, but
        // it occupies the extension-key slot — substitute the known key.
        $php = <<<'PHP'
<?php
return [
    'label' => 'LLL:EXT:' . Configuration::EXT_KEY . '/Resources/Private/Language/locallang_db.xlf:pages.tx_status',
];
PHP;

        $keys = array_column($this->toArray($this->references($php, 'my_ext')), 0);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:pages.tx_status'],
            $keys,
        );
    }

    public function testDoesNotSubstituteClassConstantConcatWithoutExtensionKey(): void
    {
        // Backward compatibility: callers that do not pass an extension key get
        // the previous behaviour (the unresolvable constant means no candidate).
        $php = <<<'PHP'
<?php
return ['label' => 'LLL:EXT:' . Configuration::EXT_KEY . '/Resources/Private/Language/locallang_db.xlf:pages.tx_status'];
PHP;

        self::assertSame([], $this->toArray($this->references($php)));
    }

    public function testSkipsClassConstantConcatWhenAppendedKeyIsDynamic(): void
    {
        // The key fragment itself is dynamic — substituting the extension key
        // would still leave an unresolved key, so nothing must be emitted.
        $php = <<<'PHP'
<?php
return ['label' => 'LLL:EXT:' . Configuration::EXT_KEY . '/Resources/Private/Language/locallang_db.xlf:' . $dynamicKey];
PHP;

        self::assertSame([], $this->toArray($this->references($php, 'my_ext')));
    }

    public function testExtractReferencesFindsKeyedLllStringsInArbitraryText(): void
    {
        $text = "plugin.tx_my.view {\n"
            ."  templateLayouts.1 = LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:layout.default\n"
            ."}\n";

        $found = $this->toArray(LllStringExtractor::extractReferences($text));

        self::assertCount(1, $found);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:layout.default', $found[0][0]);
        self::assertSame(2, $found[0][1]);
    }

    public function testExtractReferencesStopsAtXmlAngleBracket(): void
    {
        $xml = '<label>LLL:EXT:my_ext/Resources/Private/Language/locallang_flex.xlf:field.title</label>';

        $found = $this->toArray(LllStringExtractor::extractReferences($xml));

        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang_flex.xlf:field.title', $found[0][0]);
    }

    public function testExtractReferencesStopsAtQuoteInJavaScript(): void
    {
        $js = "const label = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:btn.save';";

        $found = $this->toArray(LllStringExtractor::extractReferences($js));

        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:btn.save', $found[0][0]);
    }

    public function testExtractReferencesIgnoresWholeFileReferenceWithoutKey(): void
    {
        $text = 'mod.web_list.allowedNewTables = LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf';

        self::assertSame([], $this->toArray(LllStringExtractor::extractReferences($text)));
    }

    public function testExtractsDynamicPrefixFromDanglingPhpConcat(): void
    {
        $php = <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
return [
    'partial' => $ll . 'plugin.',
    'real'    => $ll . 'real_key',
];
PHP;

        $found = $this->toArray($this->prefixes($php));

        self::assertCount(1, $found);
        self::assertSame('plugin.', $found[0][0]);
        self::assertSame(4, $found[0][1]);
    }

    public function testYieldsNoDynamicPrefixesWhenPhpConcatIsFullyResolved(): void
    {
        $php = <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
return ['x' => $ll . 'key'];
PHP;

        self::assertSame([], $this->toArray($this->prefixes($php)));
    }

    public function testDynamicPrefixesFromPhpIgnoreWholeFileReferencesWithoutKey(): void
    {
        $php = <<<'PHP'
<?php
return ['labels' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf'];
PHP;

        self::assertSame([], $this->toArray($this->prefixes($php)));
    }

    public function testConcatenationWithoutTrailingDotIsADynamicPrefixNotAReference(): void
    {
        $php = <<<'PHP'
<?php
return $lang->sL('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:status_' . $status);
PHP;

        self::assertSame([], $this->toArray($this->references($php)));
        $found = $this->toArray($this->prefixes($php));
        self::assertCount(1, $found);
        self::assertSame('status_', $found[0][0]);
        self::assertSame(2, $found[0][1]);
    }

    public function testVariableLeadingAChainWithRuntimeOperandIsADynamicPrefix(): void
    {
        $php = <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:status_';
return $ll . $status;
PHP;

        self::assertSame([], $this->toArray($this->references($php)));
        $found = $this->toArray($this->prefixes($php));
        self::assertSame('status_', $found[0][0] ?? null);
        self::assertCount(1, $found);
    }

    public function testFormatPlaceholderStartsADynamicPrefix(): void
    {
        $php = <<<'PHP'
<?php
return sprintf('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:kind.%s', $kind);
PHP;

        self::assertSame([], $this->toArray($this->references($php)));
        $found = $this->toArray($this->prefixes($php));
        self::assertSame([['kind.', 2]], $found);
    }

    public function testInterpolatedStringStartsADynamicPrefix(): void
    {
        $php = <<<'PHP'
<?php
return $lang->sL("LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:type.$type");
PHP;

        self::assertSame([], $this->toArray($this->references($php)));
        $found = $this->toArray($this->prefixes($php));
        self::assertSame([['type.', 2]], $found);
    }

    public function testLiteralAfterAnUnresolvableOperandStaysAReference(): void
    {
        $php = <<<'PHP'
<?php
return $unknown . 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real_key';
PHP;

        $found = $this->toArray($this->references($php));
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real_key', $found[0][0] ?? null);
    }

    public function testExtractsDynamicPrefixFromDanglingYamlValue(): void
    {
        $yaml = <<<'YAML'
prefix: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:history.record.'
real:   'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:key'
YAML;

        $found = $this->toArray(LllStringExtractor::extractDynamicPrefixesFromYaml($yaml));

        self::assertCount(1, $found);
        self::assertSame('history.record.', $found[0][0]);
        self::assertSame(1, $found[0][1]);
    }

    public function testDynamicPrefixesFromYamlIgnoreWholeFileReferences(): void
    {
        $yaml = <<<'YAML'
labels: 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf'
YAML;

        self::assertSame([], $this->toArray(LllStringExtractor::extractDynamicPrefixesFromYaml($yaml)));
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function references(string $php, ?string $extensionKey = null, ?ClassConstantIndex $constants = null): array
    {
        return array_map(static fn (ReferenceOccurrence $occurrence): array => [$occurrence->key, $occurrence->line], LllStringExtractor::extractFromPhp($php, 'Demo.php', $extensionKey, $constants)->occurrences);
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function prefixes(string $php, ?string $extensionKey = null, ?ClassConstantIndex $constants = null): array
    {
        return array_map(static fn (DynamicReferenceCandidate $candidate): array => [$candidate->staticPrefix, $candidate->line], LllStringExtractor::extractFromPhp($php, 'Demo.php', $extensionKey, $constants)->dynamicCandidates);
    }

    /**
     * @param iterable<array{0: string, 1: int}> $iterable
     *
     * @return list<array{0: string, 1: int}>
     */
    private function toArray(iterable $iterable): array
    {
        $out = [];
        foreach ($iterable as $item) {
            $out[] = $item;
        }

        return $out;
    }
}
