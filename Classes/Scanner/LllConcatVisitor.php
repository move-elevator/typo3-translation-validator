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

use PhpParser\Node\Expr\{Assign, Variable};
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\{Identifier, Name};
use PhpParser\Node\Scalar\{InterpolatedString, String_};
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\{Node, NodeVisitorAbstract};

use function count;
use function is_string;

/**
 * LllConcatVisitor.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class LllConcatVisitor extends NodeVisitorAbstract
{
    /** @var list<array{0: string, 1: int, 2: int}> value, line, {@see spl_object_id()} of the literal */
    private array $directLiterals = [];

    /** @var list<array{0: list<Node>, 1: string|null, 2: int}> flattened chain, enclosing class short name, start line */
    private array $concats = [];

    /** @var array{resolved: list<array{0: string, 1: int}>, leading: list<array{0: string, 1: int}>, covered: array<int, true>}|null */
    private ?array $analysis = null;

    /**
     * Nested `Concat` nodes already covered by a recorded chain.
     *
     * @var array<int, true> keyed by {@see spl_object_id()}
     */
    private array $consumedConcats = [];

    /** @var list<string|null> short names of the classes currently being traversed, null for anonymous ones */
    private array $classStack = [];

    private readonly ConcatOperandResolver $resolver;

    /**
     * @param string|null             $extensionKey see {@see ConcatOperandResolver}
     * @param ClassConstantIndex|null $constants    see {@see ConcatOperandResolver}
     */
    public function __construct(?string $extensionKey = null, ?ClassConstantIndex $constants = null)
    {
        $this->resolver = new ConcatOperandResolver($extensionKey, $constants);
    }

    public function enterNode(Node $node): null
    {
        if ($node instanceof ClassLike) {
            $this->enterClassLike($node);
        } elseif ($node instanceof Assign) {
            $this->recordAssignmentNode($node);
        } elseif ($node instanceof String_) {
            $this->recordStringLiteral($node);
        } elseif ($node instanceof Concat) {
            $this->recordConcat($node);
        } elseif ($node instanceof InterpolatedString) {
            $this->recordInterpolation($node);
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if ($node instanceof ClassLike) {
            array_pop($this->classStack);
        }

        return null;
    }

    /**
     * Complete literals and fully resolved chains. The leading literal of a chain
     * that cannot be resolved completely is left out: it is a prefix a runtime
     * value completes, see {@see getUnresolvedLeadingValues()}.
     *
     * @return iterable<array{0: string, 1: int}>
     */
    public function getCandidates(): iterable
    {
        $analysis = $this->analyse();
        foreach ($this->directLiterals as [$value, $line, $id]) {
            if (!isset($analysis['covered'][$id])) {
                yield [$value, $line];
            }
        }

        yield from $analysis['resolved'];
    }

    /**
     * For each chain that stays unresolvable (a runtime operand): the text
     * resolved up to the first operand that could not be, when it already
     * contains an ``LLL:EXT:`` reference.
     *
     * @return list<array{0: string, 1: int}>
     */
    public function getUnresolvedLeadingValues(): array
    {
        return $this->analyse()['leading'];
    }

    /**
     * @return array{resolved: list<array{0: string, 1: int}>, leading: list<array{0: string, 1: int}>, covered: array<int, true>}
     */
    private function analyse(): array
    {
        if (null !== $this->analysis) {
            return $this->analysis;
        }

        $resolved = [];
        $leading = [];
        $covered = [];
        foreach ($this->concats as [$operands, $enclosingClass, $line]) {
            [$value, $complete] = $this->resolver->resolveOperands($operands, $enclosingClass);
            if (!str_contains($value, ConcatOperandResolver::LLL_PREFIX)) {
                continue;
            }
            if ($complete) {
                $resolved[] = [$value, $line];
                continue;
            }

            $leading[] = [$value, $line];
            $literalId = $this->leadingLiteralId($operands[0]);
            if (null !== $literalId) {
                $covered[$literalId] = true;
            }
        }

        return $this->analysis = ['resolved' => $resolved, 'leading' => $leading, 'covered' => $covered];
    }

    /**
     * The literal a chain starts with, directly or through a variable assigned from it.
     */
    private function leadingLiteralId(Node $first): ?int
    {
        if ($first instanceof String_) {
            return spl_object_id($first);
        }

        return $first instanceof Variable && is_string($first->name) ? $this->resolver->literalIdOf($first->name) : null;
    }

    private function enterClassLike(ClassLike $node): void
    {
        // An anonymous class pushes null: `self::` inside it is not the outer class
        $this->classStack[] = $node->name instanceof Identifier ? $node->name->toString() : null;
    }

    private function recordAssignmentNode(Assign $node): void
    {
        if ($node->var instanceof Variable && is_string($node->var->name)) {
            $this->resolver->recordAssignment($node->var->name, $node->expr);
        }
    }

    private function recordStringLiteral(String_ $node): void
    {
        // Skip the vast majority of non-LLL literals ('input', 'select',
        // 'passthrough', …) that appear in TCA arrays — collecting them
        // would waste memory and force a second filter pass downstream.
        // `str_contains` (not `str_starts_with`) because TCA `showitem`
        // strings embed the reference after a marker prefix, e.g.
        // `--div--;LLL:EXT:…:key, field1` or `--palette--;;LLL:EXT:…:key`.
        if (str_contains($node->value, ConcatOperandResolver::LLL_PREFIX)) {
            $this->directLiterals[] = [$node->value, $node->getStartLine(), spl_object_id($node)];
        }
    }

    /**
     * Records the operands of a `.` chain, once, from its outermost node.
     *
     * Recording nested spine nodes as well made a chain of n operands produce n
     * candidates, each of which was then flattened recursively — cubic in n, so
     * a generated file building a long string with `.` could stall the scan for
     * minutes. It also produced duplicate findings, because a truncated
     * sub-chain is not a value that exists at runtime.
     *
     * A `Concat` reached through some other node (a function argument, an array
     * element) is not on this chain's spine and is still recorded on its own.
     */
    private function recordConcat(Concat $node): void
    {
        if (isset($this->consumedConcats[spl_object_id($node)])) {
            return;
        }

        $operands = [];
        $stack = [$node];
        while ([] !== $stack) {
            $current = array_pop($stack);
            if (!$current instanceof Concat) {
                $operands[] = $current;
                continue;
            }
            $this->consumedConcats[spl_object_id($current)] = true;
            $stack[] = $current->right;
            $stack[] = $current->left;
        }

        $count = count($this->classStack);
        $this->concats[] = [$operands, $count > 0 ? $this->classStack[$count - 1] : null, $node->getStartLine()];
    }

    private function recordInterpolation(InterpolatedString $node): void
    {
        $count = count($this->classStack);
        $this->concats[] = [array_values($node->parts), $count > 0 ? $this->classStack[$count - 1] : null, $node->getStartLine()];
    }
}
