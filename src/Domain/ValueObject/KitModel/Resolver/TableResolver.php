<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;

/**
 * Product chosen by the values of one or more options. Empty cells are simply not listed.
 */
final class TableResolver implements Resolver
{
    /**
     * @var array<string, ComponentTarget>
     */
    private array $targets = [];

    /**
     * @param int[] $attributeGroupIds
     * @param TableCell[] $cells
     */
    public function __construct(
        public readonly array $attributeGroupIds,
        public readonly array $cells
    ) {
        foreach ($cells as $cell) {
            $this->targets[$this->key($cell->attributeIds)] = $cell->target;
        }
    }

    public function resolve(OptionSet $optionSet): ?ComponentTarget
    {
        return $this->targets[$this->key($optionSet->attributeIds)] ?? null;
    }

    public function targets(): array
    {
        return array_map(static fn (TableCell $cell): ComponentTarget => $cell->target, $this->cells);
    }

    /**
     * @param array<int, int> $attributeIds Attribute group ID => attribute ID
     */
    public function key(array $attributeIds): string
    {
        return implode('-', array_map(
            static fn (int $groupId): int => $attributeIds[$groupId] ?? 0,
            $this->attributeGroupIds
        ));
    }
}
