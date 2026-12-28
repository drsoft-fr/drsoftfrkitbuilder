<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Component product, as read in the shop. Prices are base prices, tax excluded, without any
 * discount (specification §5.7).
 */
final class ComponentProduct
{
    /**
     * @param int $quantity Stock of a product without combinations
     * @param bool $tracksStock False for a virtual product
     * @param bool $isKit True when the module manages this product as a kit
     * @param ComponentCombination[] $combinations
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $reference,
        public readonly Rational $price,
        public readonly Rational $weight,
        public readonly Dimensions $dimensions,
        public readonly int $taxRulesGroupId,
        public readonly int $quantity,
        public readonly bool $active = true,
        public readonly bool $tracksStock = true,
        public readonly bool $isKit = false,
        public readonly array $combinations = []
    ) {
    }

    public function combination(int $combinationId): ?ComponentCombination
    {
        foreach ($this->combinations as $combination) {
            if ($combination->id === $combinationId) {
                return $combination;
            }
        }

        return null;
    }
}
