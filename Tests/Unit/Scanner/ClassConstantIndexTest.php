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

use MoveElevator\Typo3TranslationValidator\Scanner\ClassConstantIndex;
use PHPUnit\Framework\TestCase;

/**
 * ClassConstantIndexTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ClassConstantIndexTest extends TestCase
{
    public function testCollectsStringClassConstantByShortName(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php namespace In2code\\Powermail\\Domain\\Model; class Answer { public const TABLE_NAME = 'tx_powermail_domain_model_answer'; }");

        self::assertSame('tx_powermail_domain_model_answer', $index->lookup('Answer', 'TABLE_NAME'));
    }

    public function testReturnsNullForUnknownConstant(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Answer { public const TABLE_NAME = 'x'; }");

        self::assertNull($index->lookup('Answer', 'MISSING'));
    }

    public function testReturnsNullForUnknownClass(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Answer { public const TABLE_NAME = 'x'; }");

        self::assertNull($index->lookup('Field', 'TABLE_NAME'));
    }

    public function testIgnoresNonStringConstantValues(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource('<?php class Demo { public const COUNT = 5; public const COMPUTED = self::COUNT; }');

        self::assertNull($index->lookup('Demo', 'COUNT'));
        self::assertNull($index->lookup('Demo', 'COMPUTED'));
    }

    public function testCollectsConstantsFromMultipleClassesAndSources(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Answer { public const TABLE_NAME = 'tx_answer'; }");
        $index->addSource("<?php class Field { public const TABLE_NAME = 'tx_field'; }");

        self::assertSame('tx_answer', $index->lookup('Answer', 'TABLE_NAME'));
        self::assertSame('tx_field', $index->lookup('Field', 'TABLE_NAME'));
    }

    public function testIgnoresUnparseablePhpQuietly(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource('<?php class Broken { const ');

        self::assertNull($index->lookup('Broken', 'ANYTHING'));
    }

    public function testCollectsStaticPropertyStringDefault(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class AddAutocompleteTokens { public static string \$LLL = 'LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:autocomplete_token.'; }");

        self::assertSame(
            'LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:autocomplete_token.',
            $index->lookupProperty('AddAutocompleteTokens', 'LLL'),
        );
    }

    public function testCollectsNonStaticPropertyStringDefault(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Demo { protected string \$lll = 'x'; }");

        self::assertSame('x', $index->lookupProperty('Demo', 'lll'));
    }

    public function testReturnsNullForUnknownStaticProperty(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Demo { public static string \$LLL = 'x'; }");

        self::assertNull($index->lookupProperty('Demo', 'MISSING'));
        self::assertNull($index->lookupProperty('Other', 'LLL'));
    }

    public function testStaticPropertyAndConstantDoNotCollide(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Demo { public const LLL = 'const-value'; public static string \$LLL = 'prop-value'; }");

        self::assertSame('const-value', $index->lookup('Demo', 'LLL'));
        self::assertSame('prop-value', $index->lookupProperty('Demo', 'LLL'));
    }

    public function testCollectsMembersOfInterfacesTraitsAndEnums(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource(<<<'PHP'
<?php
interface HasKey { public const KEY = 'interface-key'; }
trait Keyed { protected static string $label = 'trait-label'; }
enum Status: string { case Active = 'a'; public const TABLE = 'enum-table'; }
PHP);

        self::assertSame('interface-key', $index->lookup('HasKey', 'KEY'));
        self::assertSame('trait-label', $index->lookupProperty('Keyed', 'label'));
        self::assertSame('enum-table', $index->lookup('Status', 'TABLE'));
    }

    public function testCollectsTypedAndMultipleConstantsInOneStatement(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php final class Demo { final public const string A = 'a', B = 'b'; const C = ['x'], D = 'd'; }");

        self::assertSame('a', $index->lookup('Demo', 'A'));
        self::assertSame('b', $index->lookup('Demo', 'B'));
        self::assertNull($index->lookup('Demo', 'C'));
        self::assertSame('d', $index->lookup('Demo', 'D'));
    }

    public function testAcceptsReservedWordsAsConstantNames(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Demo { const DEFAULT = 'fallback'; }");

        self::assertSame('fallback', $index->lookup('Demo', 'DEFAULT'));
    }

    public function testIgnoresConcatenatedValues(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Demo { const A = 'a' . 'b'; public static \$p = 'a' . 'b'; }");

        self::assertNull($index->lookup('Demo', 'A'));
        self::assertNull($index->lookupProperty('Demo', 'p'));
    }

    public function testDecodesEscapesOfQuotedStrings(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource('<?php class Demo { const SINGLE = \'it\\\'s\'; const DOUBLE = "tab\\there"; }');

        self::assertSame("it's", $index->lookup('Demo', 'SINGLE'));
        self::assertSame("tab\there", $index->lookup('Demo', 'DOUBLE'));
    }

    public function testIgnoresVariablesOutsideOfMemberDeclarations(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource(<<<'PHP'
<?php
class Demo {
    public function __construct(private string $promoted = 'promoted', private int $n = 0) {}
    public function run(string $argument = 'argument', int $count = 0): void
    {
        static $cache = 'cache';
        $local = 'local';
        $fn = static function (string $inner = 'inner'): void {};
    }
}
PHP);

        foreach (['promoted', 'argument', 'cache', 'local', 'inner'] as $name) {
            self::assertNull($index->lookupProperty('Demo', $name), $name);
        }
    }

    public function testIgnoresMembersOfAnonymousClasses(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource(<<<'PHP'
<?php
class Outer {
    public function make(): object
    {
        return new class(function () { return 1; }) { const HIDDEN = 'hidden'; public string $p = 'hidden'; };
    }
    const VISIBLE = 'visible';
}
PHP);

        self::assertNull($index->lookup('', 'HIDDEN'));
        self::assertNull($index->lookup('Outer', 'HIDDEN'));
        self::assertSame('visible', $index->lookup('Outer', 'VISIBLE'));
    }

    public function testClassConstantFetchDoesNotOpenAClassBody(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource(<<<'PHP'
<?php
class Demo {
    public function name(): string { return self::class; }
    public function other(): void { static $leak = 'leak'; }
    const AFTER = 'after';
}
PHP);

        self::assertSame('after', $index->lookup('Demo', 'AFTER'));
        self::assertNull($index->lookupProperty('Demo', 'leak'));
    }

    public function testLastDeclarationWins(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php class Demo { const A = 'first'; }");
        $index->addSource("<?php class Demo { const A = 'second'; }");

        self::assertSame('second', $index->lookup('Demo', 'A'));
    }

    public function testLastDeclarationWinsWithinOneSource(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource("<?php namespace One { class Demo { const A = 'first'; } } namespace Two { class Demo { const A = 'second'; } }");

        self::assertSame('second', $index->lookup('Demo', 'A'));
    }

    public function testPunctuationInsideStringsDoesNotCloseBlocks(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource(<<<'PHP'
<?php
class Demo {
    public function f(string $x): string { return "$x}" . "$x)" . "{{"; }
    const KEY = 'key';
    public string $prop = 'prop';
}
PHP);

        self::assertSame('key', $index->lookup('Demo', 'KEY'));
        self::assertSame('prop', $index->lookupProperty('Demo', 'prop'));
    }

    public function testSkipsLiteralsWithInvalidEscapes(): void
    {
        $index = new ClassConstantIndex();
        $index->addSource('<?php class Demo { const BAD = "\\u{FFFFFFFF}"; const GOOD = \'good\'; }');

        self::assertNull($index->lookup('Demo', 'BAD'));
        self::assertSame('good', $index->lookup('Demo', 'GOOD'));
    }
}
