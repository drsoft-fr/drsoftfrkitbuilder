<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Combination of a component product, as read in the shop.
 */
final class ComponentCombination
{
    /**
     * @param array<int, int> $attributeIds Attribute group ID => attribute ID
     */
    public function __construct(
        public readonly int $id,
        public readonly array $attributeIds,
        public readonly string $label,
        public readonly string $reference,
        public readonly Rational $priceImpact,
        public readonly Rational $weightImpact,
        public readonly int $quantity
    ) {
    }
}
