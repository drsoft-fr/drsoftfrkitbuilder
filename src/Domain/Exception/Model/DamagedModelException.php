<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Model;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use Throwable;

/**
 * The stored data of a model cannot be read: changed outside the module, or cut.
 */
final class DamagedModelException extends DomainException
{
    public static function forModel(int $modelId, Throwable $previous): self
    {
        return new self(sprintf('The stored data of the model %d is damaged: %s', $modelId, $previous->getMessage()), 0, $previous);
    }
}
