<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Port;

interface ProductCheckerInterface
{
    /**
     * @param int[] $productIds
     *
     * @return array<int, array{active: bool, combinationIds: int[]}> By product ID, only for the products that exist
     */
    public function states(array $productIds): array;
}
