<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;

final class MappedOption implements MappingRule
{
    /**
     * @param int $optionGroupId Attribute group of the kit option
     * @param array<int, int> $attributeIds Kit option value => component attribute value
     */
    public function __construct(
        private readonly int $componentGroupId,
        public readonly int $optionGroupId,
        public readonly array $attributeIds
    ) {
    }

    public function componentGroupId(): int
    {
        return $this->componentGroupId;
    }

    public function componentAttributeIds(): array
    {
        return array_values(array_unique($this->attributeIds));
    }

    public function attributeIdFor(OptionSet $optionSet): ?int
    {
        return $this->attributeIds[$optionSet->attributeId($this->optionGroupId)] ?? null;
    }
}
