<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Command;

/**
 * The product stops being a kit. It keeps its combinations as they are.
 */
final class DetachKitCommand
{
    public function __construct(public readonly int $productId)
    {
    }
}
