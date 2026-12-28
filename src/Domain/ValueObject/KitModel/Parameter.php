<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Named number of a model; each kit can give its own value (specification §5.2).
 */
final class Parameter
{
    public function __construct(
        public readonly string $code,
        public readonly string $label,
        public readonly Rational $defaultValue,
        public readonly ?string $unit = null
    ) {
    }
}
