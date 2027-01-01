<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Kit;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use Throwable;

/**
 * The stored data of a kit cannot be read: changed outside the module, or cut.
 */
final class DamagedKitException extends DomainException
{
    public static function forProduct(int $productId, Throwable $previous): self
    {
        return new self(sprintf('The stored data of the kit of the product %d is damaged: %s', $productId, $previous->getMessage()), 0, $previous);
    }
}
