<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula\Node;

use DrSoftFr\Module\KitBuilder\Domain\Formula\EvaluationContext;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

final class NegationNode implements Node
{
    public function __construct(private readonly Node $operand)
    {
    }

    public function evaluate(EvaluationContext $context): Rational
    {
        return $this->operand->evaluate($context)->negate();
    }
}
