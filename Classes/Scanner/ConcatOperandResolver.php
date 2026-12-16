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

use PhpParser\Node;
use PhpParser\Node\Expr\{ClassConstFetch, PropertyFetch, StaticPropertyFetch, Variable};
use PhpParser\Node\{Expr, InterpolatedStringPart};
use PhpParser\Node\{Identifier, Name, VarLikeIdentifier};
use PhpParser\Node\Scalar\String_;

use function array_key_exists;
use function in_array;
use function is_string;

/**
 * ConcatOperandResolver.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ConcatOperandResolver
{
    private const LLL_PREFIX = 'LLL:EXT:';

    /**
     * Maps variable name → resolved literal value, or null if the variable is
     * ambiguous (reassigned with a different value or assigned to a non-literal).
     *
     * @var array<string, string|null>
     */
    private array $varMap = [];

    /**
     * Literal assigned to each variable, by {@see spl_object_id()}, so a chain
     * led by the variable can cover it like a leading literal.
     *
     * @var array<string, int>
     */
    private array $varLiteralIds = [];

    /**
     * @param string|null             $extensionKey when set, unresolvable operands sitting in
     *                                              the extension-key slot (directly after the
     *                                              ``LLL:EXT:`` prefix) are substituted with
     *                                              this key — covers the pervasive
     *                                              ``'LLL:EXT:' . self::EXT_KEY . '/…:key'`` idiom
     * @param ClassConstantIndex|null $constants    when set, explicit
     *                                              ``ClassName::CONST`` operands are
     *                                              resolved against this extension-wide
     *                                              index — covers the pervasive
     *                                              ``Model::TABLE_NAME . '.field'`` TCA idiom
     */
    public function __construct(
        private readonly ?string $extensionKey = null,
        private readonly ?ClassConstantIndex $constants = null,
    ) {}

    public function literalIdOf(string $varName): ?int
    {
        return $this->varLiteralIds[$varName] ?? null;
    }

    public function recordAssignment(string $varName, Expr $expr): void
    {
        if (!$expr instanceof String_) {
            $this->varMap[$varName] = null;

            return;
        }

        if (array_key_exists($varName, $this->varMap) && $this->varMap[$varName] !== $expr->value) {
            $this->varMap[$varName] = null;

            return;
        }

        $this->varMap[$varName] = $expr->value;
        $this->varLiteralIds[$varName] = spl_object_id($expr);
    }

    /**
     * @param list<Node> $operands in source order
     *
     * @return array{0: string, 1: bool} the text resolved so far, and whether every operand resolved
     */
    public function resolveOperands(array $operands, ?string $enclosingClass): array
    {
        $result = '';
        foreach ($operands as $operand) {
            $part = $this->resolveOperand($operand, $enclosingClass);
            if (null !== $part) {
                $result .= $part;
                continue;
            }

            // Unresolvable operand (class constant, dynamic expression, …).
            // Only tolerable in the extension-key slot directly after the
            // ``LLL:EXT:`` prefix, where the known extension key fills the gap.
            if (null !== $this->extensionKey && str_ends_with($result, self::LLL_PREFIX)) {
                $result .= $this->extensionKey;
                continue;
            }

            return [$result, false];
        }

        return [$result, true];
    }

    private function resolveOperand(Node $operand, ?string $enclosingClass): ?string
    {
        if ($operand instanceof String_ || $operand instanceof InterpolatedStringPart) {
            return $operand->value;
        }
        if ($operand instanceof Variable && is_string($operand->name)) {
            return $this->varMap[$operand->name] ?? null;
        }
        if ($operand instanceof ClassConstFetch) {
            return $this->resolveClassConstant($operand, $enclosingClass);
        }
        if ($operand instanceof StaticPropertyFetch) {
            return $this->resolveStaticProperty($operand, $enclosingClass);
        }
        if ($operand instanceof PropertyFetch) {
            return $this->resolveInstanceProperty($operand, $enclosingClass);
        }

        return null;
    }

    private function resolveClassConstant(ClassConstFetch $fetch, ?string $enclosingClass): ?string
    {
        if (null === $this->constants || !$fetch->name instanceof Identifier) {
            return null;
        }
        $class = $this->resolveClassName($fetch->class, $enclosingClass);
        if (null === $class) {
            return null;
        }

        return $this->constants->lookup($class, $fetch->name->toString());
    }

    private function resolveStaticProperty(StaticPropertyFetch $fetch, ?string $enclosingClass): ?string
    {
        if (null === $this->constants || !$fetch->name instanceof VarLikeIdentifier) {
            return null;
        }
        $class = $this->resolveClassName($fetch->class, $enclosingClass);
        if (null === $class) {
            return null;
        }

        return $this->constants->lookupProperty($class, $fetch->name->toString());
    }

    /**
     * `$this->prop` with a literal default. A subclass or the constructor may
     * overwrite it, which is the same risk as for the static properties.
     */
    private function resolveInstanceProperty(PropertyFetch $fetch, ?string $enclosingClass): ?string
    {
        if (null === $this->constants || null === $enclosingClass || !$fetch->name instanceof Identifier) {
            return null;
        }
        if (!$fetch->var instanceof Variable || 'this' !== $fetch->var->name) {
            return null;
        }

        return $this->constants->lookupProperty($enclosingClass, $fetch->name->toString());
    }

    private function resolveClassName(Node $classNode, ?string $enclosingClass): ?string
    {
        if (!$classNode instanceof Name) {
            return null;
        }
        $name = $classNode->getLast();

        return in_array($name, ['self', 'static'], true) ? $enclosingClass : $name;
    }
}
