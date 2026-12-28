<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Model;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use Throwable;

/**
 * Another save was running and the database cancelled this one: nothing was saved, it can be sent
 * again (specification §7.6).
 */
final class ModelBusyException extends DomainException
{
    public static function because(Throwable $previous): self
    {
        return new self('Another save was running. Nothing was saved: try again.', 0, $previous);
    }
}
