<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Product sold as a kit: what the calculation reads from it.
 */
final class KitProduct
{
    public function __construct(
        public readonly int $id,
        public readonly string $reference,
        public readonly Rational $price,
        public readonly Rational $weight,
        public readonly int $taxRulesGroupId
    ) {
    }
}
