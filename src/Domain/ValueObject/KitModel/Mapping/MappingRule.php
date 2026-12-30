<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;

/**
 * Says which value of one component attribute group to take (specification §5.4).
 */
interface MappingRule
{
    public function componentGroupId(): int;

    /**
     * @return int[] Every value of the component attribute that the rule can give
     */
    public function componentAttributeIds(): array;

    /**
     * @return int|null Attribute ID, null when the rule has no answer for this option set
     */
    public function attributeIdFor(OptionSet $optionSet): ?int;
}
