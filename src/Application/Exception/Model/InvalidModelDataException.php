<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Exception\Model;

use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;
use Throwable;

/**
 * Data that does not have the structure of a kit model (specification §9.6).
 */
final class InvalidModelDataException extends ApplicationException
{
    /**
     * @param string $path Place of the problem, e.g. "lines.2.resolver.type"
     */
    public function __construct(public readonly string $path, string $problem, ?Throwable $previous = null)
    {
        parent::__construct(sprintf('%s: %s', '' === $path ? 'model' : $path, $problem), 0, $previous);
    }
}
