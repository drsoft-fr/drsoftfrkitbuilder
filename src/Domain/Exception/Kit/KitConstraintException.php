<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Kit;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;

/**
 * Kit built with values that make no sense.
 */
final class KitConstraintException extends DomainException
{
}
