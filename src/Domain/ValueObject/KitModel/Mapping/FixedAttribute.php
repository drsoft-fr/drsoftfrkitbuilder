<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;

final class FixedAttribute implements MappingRule
{
    public function __construct(
        private readonly int $componentGroupId,
        public readonly int $attributeId
    ) {
    }

    public function componentGroupId(): int
    {
        return $this->componentGroupId;
    }

    public function componentAttributeIds(): array
    {
        return [$this->attributeId];
    }

    public function attributeIdFor(OptionSet $optionSet): int
    {
        return $this->attributeId;
    }
}
