<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Exception\Kit;

use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;

/**
 * A disabled model takes no new kit.
 */
final class InactiveModelException extends ApplicationException
{
    public static function forModel(int $modelId): self
    {
        return new self(sprintf('The model %d is disabled.', $modelId));
    }
}
