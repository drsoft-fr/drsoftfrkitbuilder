<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Exception;

/**
 * Multistore was enabled after the installation: the module refuses to write (specification §9.7).
 */
final class MultistoreEnabledException extends ApplicationException
{
    public static function create(): self
    {
        return new self('The module does not support multistore: nothing was saved.');
    }
}
