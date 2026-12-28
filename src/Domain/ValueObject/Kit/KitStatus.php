<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit;

/**
 * Specification §7.7.
 */
enum KitStatus: string
{
    case New = 'new';
    case Synced = 'synced';
    case ToResync = 'to_resync';
    case Error = 'error';
}
