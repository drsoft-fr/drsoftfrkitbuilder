<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Entity;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\Condition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Line;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ModelSettings;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Option;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Parameter;

/**
 * Reusable set of rules (specification §5). It may be incomplete or wrong while it is being
 * edited: ModelValidator says so, and KitCalculator refuses to compute an invalid one.
 */
final class KitModel
{
    /**
     * @param Option[] $options In display order
     * @param Parameter[] $parameters
     * @param Line[] $lines In display order
     * @param Condition[] $exclusions Option sets matching one of them are not sold
     */
    public function __construct(
        public readonly array $options,
        public readonly array $parameters,
        public readonly array $lines,
        public readonly array $exclusions,
        public readonly ModelSettings $settings
    ) {
    }

    public function option(int $attributeGroupId): ?Option
    {
        foreach ($this->options as $option) {
            if ($option->attributeGroupId === $attributeGroupId) {
                return $option;
            }
        }

        return null;
    }

    /**
     * @return Line[]
     */
    public function activeLines(): array
    {
        return array_values(array_filter($this->lines, static fn (Line $line): bool => $line->active));
    }
}
