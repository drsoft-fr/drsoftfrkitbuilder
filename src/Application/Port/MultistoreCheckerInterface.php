<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Port;

interface MultistoreCheckerInterface
{
    public function isEnabled(): bool;
}
