<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Kit;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use Throwable;

/**
 * A product has one kit at most.
 */
final class ProductAlreadyKitException extends DomainException
{
    public static function forProduct(int $productId, Throwable $previous): self
    {
        return new self(sprintf('The product %d is already a kit.', $productId), 0, $previous);
    }
}
