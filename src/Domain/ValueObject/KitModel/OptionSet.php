<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel;

use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelConstraintException;

/**
 * One value per option: one combination of the kit product.
 */
final class OptionSet
{
    /**
     * @param array<int, int> $attributeIds Attribute group ID => attribute ID
     */
    public function __construct(public readonly array $attributeIds)
    {
    }

    public function attributeId(int $attributeGroupId): int
    {
        return $this->attributeIds[$attributeGroupId]
            ?? throw new ModelConstraintException(sprintf('No option on attribute group %d.', $attributeGroupId));
    }

    public function has(int $attributeGroupId): bool
    {
        return isset($this->attributeIds[$attributeGroupId]);
    }

    public function signature(): string
    {
        return self::signatureOf($this->attributeIds);
    }

    /**
     * Signature of any combination, from its attribute IDs in any order (specification §4).
     *
     * @param int[] $attributeIds
     */
    public static function signatureOf(array $attributeIds): string
    {
        sort($attributeIds, SORT_NUMERIC);

        return implode('-', $attributeIds);
    }
}
