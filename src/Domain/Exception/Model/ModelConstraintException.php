<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Model;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;

/**
 * Part of a kit model built with values that make no sense.
 */
final class ModelConstraintException extends DomainException
{
}
