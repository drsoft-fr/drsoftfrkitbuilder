<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Command;

/**
 * Attaches a product to a model. Nothing changes in the shop.
 */
final class AdoptKitCommand
{
    public function __construct(
        public readonly int $productId,
        public readonly int $modelId
    ) {
    }
}
