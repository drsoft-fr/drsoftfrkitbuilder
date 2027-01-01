<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Command;

/**
 * Replaces all the values set on a kit.
 */
final class ChangeKitParametersCommand
{
    /**
     * @param int $modelId Model of the kit when it was read
     * @param array<string, string> $parameters Parameter code => decimal number; an absent parameter takes the value of the model
     */
    public function __construct(
        public readonly int $productId,
        public readonly int $modelId,
        public readonly int $lockVersion,
        public readonly array $parameters
    ) {
    }
}
