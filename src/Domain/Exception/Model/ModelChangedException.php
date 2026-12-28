<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Model;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;

/**
 * The model was saved or deleted by someone else since it was read (specification §7.6).
 */
final class ModelChangedException extends DomainException
{
    public static function forModel(int $modelId): self
    {
        return new self(sprintf('The model %d was changed or deleted since it was opened.', $modelId));
    }
}
