<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Command;

final class DuplicateKitModelCommand
{
    /**
     * @param string $suffix Added to the name of the copy, e.g. "(copy)"
     */
    public function __construct(
        public readonly int $modelId,
        public readonly string $suffix,
        public readonly ?int $employeeId = null
    ) {
    }
}
