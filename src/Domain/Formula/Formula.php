<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula;

use DrSoftFr\Module\KitBuilder\Domain\Exception\Formula\FormulaException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Number\NumberOverflowException;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Node\Node;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Parsed quantity formula (specification §5.5).
 */
final class Formula
{
    /**
     * Size of the quantity_formula column. It also bounds the nesting of parentheses.
     */
    public const MAX_LENGTH = 1000;

    /**
     * @param array<string, int> $parameterPositions Parameter code => first position in the source
     * @param array<string, int> $linePositions Line code => first position in the source
     */
    public function __construct(
        private readonly Node $root,
        public readonly array $parameterPositions,
        public readonly array $linePositions
    ) {
    }

    /**
     * @throws FormulaException
     */
    public static function parse(string $source): self
    {
        return (new Parser())->parse($source);
    }

    /**
     * @throws FormulaException
     */
    public function evaluate(EvaluationContext $context): Rational
    {
        try {
            return $this->root->evaluate($context);
        } catch (NumberOverflowException) {
            throw new FormulaException(FormulaError::NumberTooLarge, 'The result is too large');
        }
    }
}
