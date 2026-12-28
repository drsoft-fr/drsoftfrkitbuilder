<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula\Node;

use DrSoftFr\Module\KitBuilder\Domain\Formula\EvaluationContext;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;
use LogicException;

final class FunctionNode implements Node
{
    /**
     * Function name => minimum and maximum number of arguments (null: no maximum).
     */
    public const ARGUMENT_COUNTS = [
        'ceil' => [1, 1],
        'floor' => [1, 1],
        'round' => [1, 1],
        'min' => [2, null],
        'max' => [2, null],
    ];

    /**
     * @param string $name Key of ARGUMENT_COUNTS
     * @param non-empty-list<Node> $arguments
     */
    public function __construct(
        private readonly string $name,
        private readonly array $arguments
    ) {
    }

    public function evaluate(EvaluationContext $context): Rational
    {
        $values = array_map(static fn (Node $node): Rational => $node->evaluate($context), $this->arguments);

        return match ($this->name) {
            'ceil' => $values[0]->ceil(),
            'floor' => $values[0]->floor(),
            'round' => $values[0]->round(),
            'min' => array_reduce($values, static fn (Rational $a, Rational $b): Rational => $b->compare($a) < 0 ? $b : $a, $values[0]),
            'max' => array_reduce($values, static fn (Rational $a, Rational $b): Rational => $b->compare($a) > 0 ? $b : $a, $values[0]),
            default => throw new LogicException(sprintf('Unknown function "%s".', $this->name)),
        };
    }
}
