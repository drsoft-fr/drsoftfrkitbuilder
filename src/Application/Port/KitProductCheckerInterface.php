<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Port;

interface KitProductCheckerInterface
{
    /**
     * False for a pack or a virtual product: PrestaShop gives them no combinations.
     *
     * @return bool|null Null when the product does not exist
     */
    public function acceptsCombinations(int $productId): ?bool;
}
