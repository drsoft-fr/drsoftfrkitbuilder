<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Port;

interface AttributeCheckerInterface
{
    /**
     * @param int[] $groupIds
     *
     * @return array<int, int[]> Attribute group ID => IDs of its attributes, only for the groups that exist
     */
    public function attributeIds(array $groupIds): array;
}
