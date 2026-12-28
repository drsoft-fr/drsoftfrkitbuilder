<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue;

enum Severity: string
{
    /** Blocks saving a model or publishing a kit. */
    case Error = 'error';
    case Warning = 'warning';
}
