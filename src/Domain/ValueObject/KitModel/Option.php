<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel;

/**
 * Attribute group of the kit product and the values it uses, in display order (specification §5.1).
 */
final class Option
{
    /**
     * @param OptionValue[] $values
     */
    public function __construct(
        public readonly int $attributeGroupId,
        public readonly array $values,
        public readonly ?int $defaultAttributeId
    ) {
    }

    public function value(int $attributeId): ?OptionValue
    {
        foreach ($this->values as $value) {
            if ($value->attributeId === $attributeId) {
                return $value;
            }
        }

        return null;
    }
}
