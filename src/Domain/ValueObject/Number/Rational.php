<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number;

use DrSoftFr\Module\KitBuilder\Domain\Exception\Number\NumberConstraintException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Number\NumberOverflowException;

/**
 * Exact number (integer fraction), used for quantities, prices and weights.
 *
 * Floats are not an option for quantities: 0.1 * 3 / 0.1 is 3.0000000000000004, and ceil() of it
 * would add one component to every kit. Any result that does not fit is refused, never rounded.
 */
final class Rational
{
    private function __construct(
        private readonly int $numerator,
        private readonly int $denominator
    ) {
    }

    public static function fromInt(int $value): self
    {
        return self::reduce($value, 1);
    }

    /**
     * @param string $value Plain decimal number, e.g. "25", "-2.5" or "12.340000"
     */
    public static function fromString(string $value): self
    {
        if (1 !== preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/D', $value, $parts)) {
            throw new NumberConstraintException(sprintf('"%s" is not a decimal number.', $value));
        }

        $decimals = rtrim($parts[3] ?? '', '0');
        $digits = ltrim($parts[2] . $decimals, '0');

        // 18 digits always fit in a 64-bit integer.
        if (strlen($digits) > 18 || strlen($decimals) > 18) {
            throw NumberOverflowException::create();
        }

        $numerator = (int) $digits;

        return self::reduce('-' === $parts[1] ? -$numerator : $numerator, 10 ** strlen($decimals));
    }

    public function add(self $other): self
    {
        $gcd = self::gcd($this->denominator, $other->denominator);
        $left = $this->numerator * intdiv($other->denominator, $gcd);
        $right = $other->numerator * intdiv($this->denominator, $gcd);

        return self::reduce($left + $right, $this->denominator * intdiv($other->denominator, $gcd));
    }

    public function subtract(self $other): self
    {
        return $this->add($other->negate());
    }

    public function multiply(self $other): self
    {
        // Reducing crosswise first keeps the intermediate products small.
        $first = self::gcd($this->numerator, $other->denominator);
        $second = self::gcd($other->numerator, $this->denominator);

        return self::reduce(
            intdiv($this->numerator, $first) * intdiv($other->numerator, $second),
            intdiv($this->denominator, $second) * intdiv($other->denominator, $first)
        );
    }

    public function divide(self $other): self
    {
        if (0 === $other->numerator) {
            throw new NumberConstraintException('Division by zero.');
        }

        $sign = $other->numerator < 0 ? -1 : 1;

        return $this->multiply(new self($sign * $other->denominator, $sign * $other->numerator));
    }

    public function negate(): self
    {
        return new self(-$this->numerator, $this->denominator);
    }

    public function floor(): self
    {
        $quotient = intdiv($this->numerator, $this->denominator);

        return new self(
            $this->numerator < 0 && 0 !== $this->numerator % $this->denominator ? $quotient - 1 : $quotient,
            1
        );
    }

    public function ceil(): self
    {
        return $this->negate()->floor()->negate();
    }

    /**
     * Nearest integer, halves away from zero (2.5 gives 3, -2.5 gives -3).
     */
    public function round(): self
    {
        $half = new self(1, 2);

        return $this->numerator < 0
            ? $this->subtract($half)->ceil()
            : $this->add($half)->floor();
    }

    /**
     * Nearest multiple of a positive step, halves away from zero.
     */
    public function roundTo(self $step): self
    {
        if ($step->sign() <= 0) {
            throw new NumberConstraintException('The rounding step must be positive.');
        }

        return $this->divide($step)->round()->multiply($step);
    }

    public function compare(self $other): int
    {
        // Whole parts first: the difference of two very distant numbers could overflow.
        $whole = $this->floor()->numerator <=> $other->floor()->numerator;

        return 0 !== $whole ? $whole : $this->subtract($other)->sign();
    }

    public function equals(self $other): bool
    {
        return $this->numerator === $other->numerator && $this->denominator === $other->denominator;
    }

    public function sign(): int
    {
        return $this->numerator <=> 0;
    }

    public function isInteger(): bool
    {
        return 1 === $this->denominator;
    }

    public function toInt(): int
    {
        if (!$this->isInteger()) {
            throw new NumberConstraintException(sprintf('%s is not a whole number.', $this->toString()));
        }

        return $this->numerator;
    }

    /**
     * Whether a DECIMAL(20,6) column keeps the exact value.
     */
    public function fitsDatabase(): bool
    {
        return 0 === 1000000 % $this->denominator
            && intdiv(abs($this->numerator), $this->denominator) < 10 ** 14;
    }

    /**
     * Rounded to 6 decimals (the precision of PrestaShop prices and weights), without trailing zeros.
     */
    public function toString(): string
    {
        $fixed = $this->toFixed(6);

        return rtrim(rtrim($fixed, '0'), '.');
    }

    /**
     * Rounded to a fixed number of decimals (1 to 9), e.g. "12.340000".
     */
    public function toFixed(int $decimals): string
    {
        if ($decimals < 1 || $decimals > 9) {
            throw new NumberConstraintException('Between 1 and 9 decimals.');
        }

        // Long division: unlike a multiplication, it cannot overflow, so any number can be printed.
        $whole = intdiv(abs($this->numerator), $this->denominator);
        $remainder = abs($this->numerator) % $this->denominator;
        $fraction = 0;

        for ($i = 0; $i < $decimals; ++$i) {
            [$digit, $remainder] = $this->nextDecimal($remainder);
            $fraction = 10 * $fraction + $digit;
        }

        if ($remainder >= $this->denominator - $remainder) {
            ++$fraction;
        }

        if ($fraction === 10 ** $decimals) {
            ++$whole;
            $fraction = 0;
        }

        $sign = $this->numerator < 0 && ($whole > 0 || $fraction > 0) ? '-' : '';

        return $sign . $whole . '.' . str_pad((string) $fraction, $decimals, '0', STR_PAD_LEFT);
    }

    /**
     * Digit and remainder of (10 * remainder) / denominator, without computing 10 * remainder.
     *
     * @return array{int, int}
     */
    private function nextDecimal(int $remainder): array
    {
        $digit = 0;
        $sum = 0;

        for ($i = 0; $i < 10; ++$i) {
            if ($sum >= $this->denominator - $remainder) {
                $sum -= $this->denominator - $remainder;
                ++$digit;
            } else {
                $sum += $remainder;
            }
        }

        return [$digit, $sum];
    }

    /**
     * PHP turns an integer overflow into a float: a float here means the result does not fit.
     */
    private static function reduce(int|float $numerator, int|float $denominator): self
    {
        if (!is_int($numerator) || !is_int($denominator) || PHP_INT_MIN === $numerator) {
            throw NumberOverflowException::create();
        }

        $gcd = self::gcd($numerator, $denominator);

        return new self(intdiv($numerator, $gcd), intdiv($denominator, $gcd));
    }

    private static function gcd(int $a, int $b): int
    {
        $a = abs($a);

        while (0 !== $b) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a;
    }
}
