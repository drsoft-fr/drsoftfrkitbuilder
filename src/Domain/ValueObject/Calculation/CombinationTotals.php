<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Calculation;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Values to write into one kit combination.
 */
final class CombinationTotals
{
    /**
     * @param Rational $price Kit price, tax excluded, before any discount
     * @param Rational $priceImpact Kit price minus the base price of the kit product
     * @param Rational $weightImpact Kit weight minus the weight of the kit product
     * @param string|null $reference Null: keep the reference the combination has
     */
    public function __construct(
        public readonly Rational $price,
        public readonly Rational $priceImpact,
        public readonly Rational $weight,
        public readonly Rational $weightImpact,
        public readonly ?string $reference,
        public readonly int $quantity
    ) {
    }
}
