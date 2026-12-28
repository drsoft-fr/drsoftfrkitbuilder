<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Shop;

use DrSoftFr\Module\KitBuilder\Application\Port\MultistoreCheckerInterface;
use Shop;

final class MultistoreChecker implements MultistoreCheckerInterface
{
    public function isEnabled(): bool
    {
        return Shop::isFeatureActive();
    }
}
