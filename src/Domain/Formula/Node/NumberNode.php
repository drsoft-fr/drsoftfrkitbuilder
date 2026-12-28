<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula\Node;

use DrSoftFr\Module\KitBuilder\Domain\Formula\EvaluationContext;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

final class NumberNode implements Node
{
    public function __construct(private readonly Rational $value)
    {
    }

    public function evaluate(EvaluationContext $context): Rational
    {
        return $this->value;
    }
}
