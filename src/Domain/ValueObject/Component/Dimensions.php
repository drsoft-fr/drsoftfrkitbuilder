<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

final class Dimensions
{
    public function __construct(
        public readonly Rational $width,
        public readonly Rational $height,
        public readonly Rational $depth
    ) {
    }

    /**
     * Largest value of each side.
     */
    public function envelope(self $other): self
    {
        $max = static fn (Rational $a, Rational $b): Rational => $a->compare($b) >= 0 ? $a : $b;

        return new self(
            $max($this->width, $other->width),
            $max($this->height, $other->height),
            $max($this->depth, $other->depth)
        );
    }
}
