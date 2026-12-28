<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel;

use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelConstraintException;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Rounding of the computed kit price, tax excluded (specification §5.7).
 */
final class PriceRounding
{
    private function __construct(public readonly ?Rational $step)
    {
    }

    /**
     * No rounding beyond the 6 decimals PrestaShop stores.
     */
    public static function none(): self
    {
        return new self(null);
    }

    public static function toCent(): self
    {
        return new self(Rational::fromString('0.01'));
    }

    public static function toStep(Rational $step): self
    {
        if ($step->sign() <= 0) {
            throw new ModelConstraintException('The rounding step must be positive.');
        }

        return new self($step);
    }

    public function apply(Rational $price): Rational
    {
        return $price->roundTo($this->step ?? Rational::fromString('0.000001'));
    }
}
