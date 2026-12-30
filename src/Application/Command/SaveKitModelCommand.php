<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Command;

use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;

final class SaveKitModelCommand
{
    /**
     * @param string|null $creationKey For a new model: the same creation sent twice makes one model
     */
    public function __construct(
        public readonly KitModel $model,
        public readonly ?int $employeeId = null,
        public readonly ?string $creationKey = null
    ) {
    }
}
