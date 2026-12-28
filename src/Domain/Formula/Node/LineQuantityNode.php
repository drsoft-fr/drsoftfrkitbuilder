<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula\Node;

use DrSoftFr\Module\KitBuilder\Domain\Formula\EvaluationContext;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

final class LineQuantityNode implements Node
{
    public function __construct(
        private readonly string $code,
        private readonly int $position
    ) {
    }

    public function evaluate(EvaluationContext $context): Rational
    {
        return $context->lineQuantity($this->code, $this->position);
    }
}
