<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Kit;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;

/**
 * The kit or its model was saved since the kit was read (specification §7.6).
 */
final class KitChangedException extends DomainException
{
    public static function forProduct(int $productId): self
    {
        return new self(sprintf('The kit of the product %d was changed since it was opened.', $productId));
    }
}
