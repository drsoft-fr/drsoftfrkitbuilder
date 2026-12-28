<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula;

use DrSoftFr\Module\KitBuilder\Domain\Exception\Formula\FormulaException;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Values a formula can read: the kit parameters and the quantities of the other lines.
 */
final class EvaluationContext
{
    /**
     * @param array<string, Rational> $parameters By parameter code
     * @param array<string, int> $lineQuantities By line code
     */
    public function __construct(
        private readonly array $parameters,
        private readonly array $lineQuantities
    ) {
    }

    public function parameter(string $code, int $position): Rational
    {
        return $this->parameters[$code] ?? throw new FormulaException(
            FormulaError::UnknownParameter,
            sprintf('Unknown parameter "%s"', $code),
            $position,
            ['parameter' => $code]
        );
    }

    public function lineQuantity(string $code, int $position): Rational
    {
        if (!isset($this->lineQuantities[$code])) {
            throw new FormulaException(
                FormulaError::UnknownLine,
                sprintf('Unknown line "%s"', $code),
                $position,
                ['referenced_line' => $code]
            );
        }

        return Rational::fromInt($this->lineQuantities[$code]);
    }
}
