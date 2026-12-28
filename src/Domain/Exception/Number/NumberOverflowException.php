<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Number;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;

/**
 * A number does not fit in the integers Rational is made of.
 */
final class NumberOverflowException extends DomainException
{
    public static function create(): self
    {
        return new self('The number is too large or has too many decimals.');
    }
}
