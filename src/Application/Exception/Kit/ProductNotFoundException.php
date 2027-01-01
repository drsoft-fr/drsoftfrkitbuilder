<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Exception\Kit;

use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;

/**
 * The product to adopt does not exist in the shop.
 */
final class ProductNotFoundException extends ApplicationException
{
    public static function forProduct(int $productId): self
    {
        return new self(sprintf('The product %d does not exist.', $productId));
    }
}
