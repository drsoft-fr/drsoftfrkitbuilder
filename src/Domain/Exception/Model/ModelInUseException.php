<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Model;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use Throwable;

/**
 * Kits use the model: it cannot be deleted (specification §9.1).
 */
final class ModelInUseException extends DomainException
{
    public static function forModel(int $modelId, Throwable $previous): self
    {
        return new self(sprintf('The model %d is used by at least one kit.', $modelId), 0, $previous);
    }
}
