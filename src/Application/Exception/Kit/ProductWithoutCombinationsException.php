<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Exception\Kit;

use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;

/**
 * A pack or a virtual product: PrestaShop gives them no combinations.
 */
final class ProductWithoutCombinationsException extends ApplicationException
{
    public static function forProduct(int $productId): self
    {
        return new self(sprintf('The product %d is a pack or a virtual product.', $productId));
    }
}
