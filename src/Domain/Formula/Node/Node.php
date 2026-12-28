<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula\Node;

use DrSoftFr\Module\KitBuilder\Domain\Formula\EvaluationContext;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Part of a parsed formula.
 */
interface Node
{
    public function evaluate(EvaluationContext $context): Rational;
}
