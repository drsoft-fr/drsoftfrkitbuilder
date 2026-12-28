<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Model;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;

final class CircularReferenceException extends DomainException
{
    /**
     * @param string[] $path Line codes, the first one repeated at the end
     */
    public function __construct(public readonly array $path)
    {
        parent::__construct('Circular reference: ' . implode(' > ', $path));
    }
}
