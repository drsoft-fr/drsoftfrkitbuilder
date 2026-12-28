<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition;

use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelConstraintException;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;

final class ConditionTest
{
    /**
     * @param int[] $attributeIds Exactly one, except for the "in" operator
     */
    public function __construct(
        public readonly int $attributeGroupId,
        public readonly TestOperator $operator,
        public readonly array $attributeIds
    ) {
        if ([] === $attributeIds || (TestOperator::In !== $operator && 1 !== count($attributeIds))) {
            throw new ModelConstraintException('Wrong number of values for this operator.');
        }
    }

    public function matches(OptionSet $optionSet): bool
    {
        $found = in_array($optionSet->attributeId($this->attributeGroupId), $this->attributeIds, true);

        return TestOperator::NotEquals === $this->operator ? !$found : $found;
    }
}
