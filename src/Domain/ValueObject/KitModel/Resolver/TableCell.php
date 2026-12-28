<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver;

final class TableCell
{
    /**
     * @param array<int, int> $attributeIds Attribute group ID => attribute ID, one per table column
     */
    public function __construct(
        public readonly array $attributeIds,
        public readonly ComponentTarget $target
    ) {
    }
}
