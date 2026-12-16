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

namespace MoveElevator\Typo3TranslationValidator\Tests\Unit\Service;

use InvalidArgumentException;
use MoveElevator\Typo3TranslationValidator\Service\FailOnPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * FailOnPolicyTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class FailOnPolicyTest extends TestCase
{
    public function testEmptyValueNeverTriggers(): void
    {
        self::assertFalse(FailOnPolicy::fromString('')->isTriggeredBy(5, 5, 5));
    }

    /**
     * @return iterable<string, array{string, int, int, int, bool}>
     */
    public static function triggerProvider(): iterable
    {
        yield 'orphan triggers on orphans' => ['orphan', 1, 0, 0, true];
        yield 'orphan ignores uncertain and missing' => ['orphan', 0, 3, 3, false];
        yield 'orphan-uncertain triggers on uncertain' => ['orphan-uncertain', 0, 1, 0, true];
        yield 'missing triggers on missing' => ['missing', 0, 0, 1, true];
        yield 'any triggers on each kind' => ['any', 0, 0, 1, true];
        yield 'any stays quiet without findings' => ['any', 0, 0, 0, false];
        yield 'list triggers on a later kind' => ['orphan,missing', 0, 0, 2, true];
    }

    #[DataProvider('triggerProvider')]
    public function testIsTriggeredBy(string $raw, int $orphans, int $uncertain, int $missing, bool $expected): void
    {
        self::assertSame($expected, FailOnPolicy::fromString($raw)->isTriggeredBy($orphans, $uncertain, $missing));
    }

    public function testIncludesMissing(): void
    {
        self::assertTrue(FailOnPolicy::fromString('missing')->includesMissing());
        self::assertTrue(FailOnPolicy::fromString('any')->includesMissing());
        self::assertFalse(FailOnPolicy::fromString('orphan')->includesMissing());
    }

    public function testUnknownKindIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid --fail-on value "bogus". Allowed: orphan, orphan-uncertain, missing, any.');

        FailOnPolicy::fromString('orphan,bogus');
    }
}
