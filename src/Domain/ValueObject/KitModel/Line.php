<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\Condition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\MappingRule;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\Resolver;

/**
 * One kind of component in the kit: which one, how many, and when.
 */
final class Line
{
    /**
     * @param string $quantityFormula Source text: it may be wrong until the model is validated
     * @param Condition|null $condition Null: the line applies to every option set
     * @param MappingRule[] $mapping Rules that complete or replace the shared attribute groups
     */
    public function __construct(
        public readonly string $code,
        public readonly string $label,
        public readonly Resolver $resolver,
        public readonly string $quantityFormula,
        public readonly ?Condition $condition = null,
        public readonly array $mapping = [],
        public readonly bool $active = true
    ) {
    }
}
