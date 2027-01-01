<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Command;

final class ImportKitModelCommand
{
    /**
     * @param mixed $data Decoded content of the file, not checked yet
     * @param string|null $creationKey The same import sent twice makes one model
     */
    public function __construct(
        public readonly mixed $data,
        public readonly ?int $employeeId = null,
        public readonly ?string $creationKey = null
    ) {
    }
}
