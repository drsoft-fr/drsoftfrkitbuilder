<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Model;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;

final class ModelNotFoundException extends DomainException
{
    public static function forModel(int $modelId): self
    {
        return new self(sprintf('The model %d does not exist.', $modelId));
    }
}
