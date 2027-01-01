<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Exception\Kit;

use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;

/**
 * Values that are not numbers, or of parameters the model does not have.
 */
final class InvalidKitParametersException extends ApplicationException
{
    /**
     * @param string[] $codes
     */
    public function __construct(public readonly array $codes)
    {
        parent::__construct(sprintf('Invalid kit parameters: %s.', implode(', ', $codes)));
    }
}
