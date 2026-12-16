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

use PhpParser\Error;
use PhpParser\Node\Scalar\String_;
use PhpToken;

use function count;
use function in_array;

/**
 * ClassMemberTokenReader.
 *
 * Finds string class constants and string property defaults of named classes, interfaces,
 * traits and enums from the token stream, because the index needs only these literal members
 * and never a full syntax tree. Heredoc and nowdoc values, parenthesised literals and a
 * closing tag as the end of a declaration are not recognised. Tokens are compared by id, not
 * text, because ``PhpToken::is('}')`` also matches the tail of an interpolated string such as
 * ``"$x}"``.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 *
 * @internal
 */
final readonly class ClassMemberTokenReader
{
    private const CLASS_KEYWORDS = [\T_CLASS, \T_INTERFACE, \T_TRAIT, \T_ENUM];
    private const BLOCK_OPENERS = [self::BRACE_OPEN, \T_CURLY_OPEN, \T_DOLLAR_OPEN_CURLY_BRACES];
    private const BRACE_OPEN = 123;
    private const BRACE_CLOSE = 125;
    private const PAREN_OPEN = 40;
    private const PAREN_CLOSE = 41;
    private const SEMICOLON = 59;
    private const COMMA = 44;
    private const EQUALS = 61;

    /**
     * @return array{constants: array<string, string>, properties: array<string, string>} keyed ``Class::NAME`` and ``Class::$name``
     */
    public function read(string $php): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($php),
            static fn (PhpToken $token): bool => !$token->isIgnorable(),
        ));
        $constants = [];
        $properties = [];
        /** @var list<array{name: string, parens: int}|null> $frames */
        $frames = [];
        $pending = null;
        $parens = 0;

        foreach ($tokens as $i => $token) {
            $parens += (int) (self::PAREN_OPEN === $token->id) - (int) (self::PAREN_CLOSE === $token->id);
            if (in_array($token->id, self::CLASS_KEYWORDS, true)) {
                $pending = $this->nameAfter($tokens, $i) ?? $pending;
            } elseif (in_array($token->id, self::BLOCK_OPENERS, true)) {
                $frames[] = null !== $pending ? ['name' => $pending, 'parens' => $parens] : null;
                $pending = null;
            } elseif (self::BRACE_CLOSE === $token->id) {
                array_pop($frames);
            } elseif (null !== ($class = $this->memberLevelClass($frames, $parens))) {
                $this->collectConstants($tokens, $i, $class, $constants);
                $this->collectProperty($tokens, $i, $class, $properties);
            }
        }

        return ['constants' => $constants, 'properties' => $properties];
    }

    /**
     * Anonymous classes have no name, so they never become a class body here.
     *
     * @param list<PhpToken> $tokens
     */
    private function nameAfter(array $tokens, int $i): ?string
    {
        $next = $tokens[$i + 1] ?? null;

        return null !== $next && \T_STRING === $next->id ? $next->text : null;
    }

    /**
     * @param list<array{name: string, parens: int}|null> $frames
     */
    private function memberLevelClass(array $frames, int $parens): ?string
    {
        $frame = $frames[count($frames) - 1] ?? null;

        return null !== $frame && $frame['parens'] === $parens ? $frame['name'] : null;
    }

    /**
     * @param list<PhpToken>        $tokens
     * @param array<string, string> $constants
     */
    private function collectConstants(array $tokens, int $i, string $class, array &$constants): void
    {
        if (\T_CONST !== $tokens[$i]->id) {
            return;
        }

        for ($j = $i + 1; isset($tokens[$j]) && self::SEMICOLON !== $tokens[$j]->id; ++$j) {
            $value = self::EQUALS === $tokens[$j]->id ? $this->literalAt($tokens, $j + 1) : null;
            if (null !== $value) {
                $constants[$class.'::'.$tokens[$j - 1]->text] = $value;
            }
        }
    }

    /**
     * @param list<PhpToken>        $tokens
     * @param array<string, string> $properties
     */
    private function collectProperty(array $tokens, int $i, string $class, array &$properties): void
    {
        if (\T_VARIABLE !== $tokens[$i]->id || !isset($tokens[$i + 1]) || self::EQUALS !== $tokens[$i + 1]->id) {
            return;
        }

        $value = $this->literalAt($tokens, $i + 2);
        if (null !== $value) {
            $properties[$class.'::'.$tokens[$i]->text] = $value;
        }
    }

    /**
     * A string literal counts only when it is the whole expression, ``'a' . 'b'`` is no literal.
     *
     * @param list<PhpToken> $tokens
     */
    private function literalAt(array $tokens, int $i): ?string
    {
        $literal = $tokens[$i] ?? null;
        $end = $tokens[$i + 1] ?? null;
        if (null === $literal || null === $end || \T_CONSTANT_ENCAPSED_STRING !== $literal->id || !in_array($end->id, [self::COMMA, self::SEMICOLON, self::BRACE_OPEN], true)) {
            return null;
        }

        try {
            return String_::parse($literal->text);
        } catch (Error) {
            return null;
        }
    }
}
