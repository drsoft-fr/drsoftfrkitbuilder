<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula\Node;

use DrSoftFr\Module\KitBuilder\Domain\Exception\Formula\FormulaException;
use DrSoftFr\Module\KitBuilder\Domain\Formula\EvaluationContext;
use DrSoftFr\Module\KitBuilder\Domain\Formula\FormulaError;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;
use LogicException;

final class OperationNode implements Node
{
    /**
     * @param string $operator One of + - * /
     */
    public function __construct(
        private readonly string $operator,
        private readonly Node $left,
        private readonly Node $right,
        private readonly int $position
    ) {
    }

    public function evaluate(EvaluationContext $context): Rational
    {
        $left = $this->left->evaluate($context);
        $right = $this->right->evaluate($context);

        if ('/' === $this->operator && 0 === $right->sign()) {
            throw new FormulaException(FormulaError::DivisionByZero, 'Division by zero', $this->position);
        }

        return match ($this->operator) {
            '+' => $left->add($right),
            '-' => $left->subtract($right),
            '*' => $left->multiply($right),
            '/' => $left->divide($right),
            default => throw new LogicException(sprintf('Unknown operator "%s".', $this->operator)),
        };
    }
}
