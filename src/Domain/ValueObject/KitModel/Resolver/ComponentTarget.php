<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver;

/**
 * Product chosen by a resolver. Without a combination, the attribute mapping picks it.
 */
final class ComponentTarget
{
    public function __construct(
        public readonly int $productId,
        public readonly ?int $combinationId = null
    ) {
    }
}
