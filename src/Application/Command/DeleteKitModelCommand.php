<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Command;

final class DeleteKitModelCommand
{
    public function __construct(public readonly int $modelId)
    {
    }
}
