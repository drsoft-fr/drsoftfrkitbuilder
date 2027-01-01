<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Kit;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;

/**
 * The product is not a kit, or not any more.
 */
final class KitNotFoundException extends DomainException
{
    public static function forProduct(int $productId): self
    {
        return new self(sprintf('The product %d is not a kit.', $productId));
    }
}
