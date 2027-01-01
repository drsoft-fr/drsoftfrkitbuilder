<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Exception\Kit;

use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;

/**
 * A kit cannot be a component of a kit (specification §5.3).
 */
final class ProductIsComponentException extends ApplicationException
{
    /**
     * @param string[] $modelNames Models that use the product
     */
    public function __construct(int $productId, public readonly array $modelNames)
    {
        parent::__construct(sprintf('The product %d is a component of: %s.', $productId, implode(', ', $modelNames)));
    }
}
