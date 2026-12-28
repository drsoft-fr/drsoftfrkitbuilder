<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Command;

use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;

final class SaveKitModelCommand
{
    public function __construct(
        public readonly KitModel $model,
        public readonly ?int $employeeId = null
    ) {
    }
}
