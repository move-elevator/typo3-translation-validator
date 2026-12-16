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

/**
 * ClassConstantIndex.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ClassConstantIndex
{
    /** @var array<string, string> ``ShortClassName::CONST_NAME`` → literal value */
    private array $map = [];

    /** @var array<string, string> ``ShortClassName::$propertyName`` → literal default, static or not */
    private array $properties = [];

    public function addSource(string $php): void
    {
        $members = (new ClassMemberTokenReader())->read($php);
        $this->map = array_replace($this->map, $members['constants']);
        $this->properties = array_replace($this->properties, $members['properties']);
    }

    public function lookup(string $shortClassName, string $constName): ?string
    {
        return $this->map[$shortClassName.'::'.$constName] ?? null;
    }

    public function lookupProperty(string $shortClassName, string $propertyName): ?string
    {
        return $this->properties[$shortClassName.'::$'.$propertyName] ?? null;
    }
}
