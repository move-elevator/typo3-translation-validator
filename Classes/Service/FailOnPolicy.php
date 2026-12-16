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

use InvalidArgumentException;
use MoveElevator\Typo3TranslationValidator\Utility\StringUtility;

use function in_array;
use function sprintf;

/**
 * FailOnPolicy.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class FailOnPolicy
{
    private const KINDS = ['orphan', 'orphan-uncertain', 'missing'];

    /**
     * @param list<string> $kinds
     */
    private function __construct(private array $kinds) {}

    /**
     * Parse `--fail-on=orphan,missing` (or `any`).
     *
     * @throws InvalidArgumentException on an unknown kind
     */
    public static function fromString(string $raw): self
    {
        $kinds = StringUtility::splitCsv($raw);
        if (in_array('any', $kinds, true)) {
            return new self(self::KINDS);
        }

        foreach ($kinds as $kind) {
            if (!in_array($kind, self::KINDS, true)) {
                throw new InvalidArgumentException(sprintf('Invalid --fail-on value "%s". Allowed: orphan, orphan-uncertain, missing, any.', $kind), 1789000001);
            }
        }

        return new self($kinds);
    }

    public function includesMissing(): bool
    {
        return in_array('missing', $this->kinds, true);
    }

    public function isTriggeredBy(int $orphans, int $uncertainOrphans, int $missing): bool
    {
        $found = ['orphan' => $orphans, 'orphan-uncertain' => $uncertainOrphans, 'missing' => $missing];

        foreach ($this->kinds as $kind) {
            if ($found[$kind] > 0) {
                return true;
            }
        }

        return false;
    }
}
