<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Port;

/**
 * Describes the items of the shop well enough to find them again in another shop, where they have
 * other IDs. Names are by ISO code of the language, the default language of the shop first, without the
 * empty ones.
 *
 * @phpstan-type Group array{id: int, names: array<string, string>, attributes: array<int, array{id: int, names: array<string, string>}>}
 * @phpstan-type Product array{id: int, reference: string, names: array<string, string>, combinations: array<int, array{id: int, attributeIds: int[]}>}
 */
interface CatalogReaderInterface
{
    /**
     * All the attribute groups, with their internal names: several can have the same public name.
     *
     * @return Group[]
     */
    public function attributeGroups(): array;

    /**
     * @param int[] $ids
     *
     * @return Product[] Only those that exist
     */
    public function products(array $ids): array;

    /**
     * Products that may have one of these references or names. The caller compares them: the database
     * can ignore the case and the accents.
     *
     * @param string[] $references
     * @param string[] $names In any language
     *
     * @return Product[]
     */
    public function findProducts(array $references, array $names): array;
}
