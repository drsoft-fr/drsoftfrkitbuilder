<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;
use DrSoftFr\Module\KitBuilder\Application\Port\KitProductCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\ProductCheckerInterface;

/**
 * Reads the products of the shop that the models and the kits use, never writes them.
 */
final class ProductRepository implements ProductCheckerInterface, KitProductCheckerInterface
{
    public const SEARCH_LIMIT = 20;

    public function __construct(
        private readonly Connection $connection,
        private readonly string $databasePrefix
    ) {
    }

    public function states(array $productIds): array
    {
        if ([] === $productIds) {
            return [];
        }

        $states = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT p.id_product, ' . $this->active() . ' AS active, pa.id_product_attribute' . $this->from()
            . " LEFT JOIN {$this->databasePrefix}product_attribute pa ON pa.id_product = p.id_product"
            . ' WHERE p.state = 1 AND p.id_product IN (' . $this->list($productIds) . ')'
        ) as $row) {
            $id = (int) $row['id_product'];
            $states[$id] ??= ['active' => (bool) $row['active'], 'combinationIds' => []];

            if (null !== $row['id_product_attribute']) {
                $states[$id]['combinationIds'][] = (int) $row['id_product_attribute'];
            }
        }

        return $states;
    }

    public function acceptsCombinations(int $productId): ?bool
    {
        $row = $this->connection->fetchAssociative(
            "SELECT product_type, cache_is_pack, is_virtual FROM {$this->databasePrefix}product WHERE state = 1 AND id_product = ?",
            [$productId]
        );

        // The type is empty for a product older than PrestaShop 1.7.8: the two flags tell.
        return false === $row
            ? null
            : !in_array($row['product_type'], ['pack', 'virtual'], true) && !$row['cache_is_pack'] && !$row['is_virtual'];
    }

    /**
     * Products whose name or reference contains the text, or that have this ID. The product with exactly
     * this ID or this reference comes first: the limit could hide it.
     *
     * @return array<int, array{id: int, name: string, reference: string, active: bool}>
     */
    public function search(string $text, int $languageId): array
    {
        $id = ctype_digit($text) ? (int) $text : 0;

        // INSTR, not LIKE: % and _ are ordinary characters here.
        return array_map($this->product(...), $this->connection->fetchAllAssociative(
            $this->select()
            . ' WHERE p.state = 1 AND (INSTR(pl.name, ?) > 0 OR INSTR(p.reference, ?) > 0 OR p.id_product = ?)'
            . ' ORDER BY CASE WHEN p.id_product = ? THEN 0 WHEN p.reference = ? THEN 1 ELSE 2 END, pl.name, p.id_product'
            . ' LIMIT ' . self::SEARCH_LIMIT,
            [$languageId, $text, $text, $id, $id, $text]
        ));
    }

    /**
     * @param int[] $productIds
     *
     * @return array<int, array{id: int, name: string, reference: string, active: bool, combinations: array<int, array{id: int, name: string, attributeIds: array<int, int>}>}>
     */
    public function details(array $productIds, int $languageId): array
    {
        if ([] === $productIds) {
            return [];
        }

        $combinations = $this->combinations($productIds, $languageId);

        return array_map(fn (array $row): array => $this->product($row) + [
            'combinations' => $combinations[(int) $row['id_product']] ?? [],
        ], $this->connection->fetchAllAssociative(
            $this->select() . ' WHERE p.state = 1 AND p.id_product IN (' . $this->list($productIds) . ') ORDER BY p.id_product',
            [$languageId]
        ));
    }

    /**
     * Named by their attributes: "Colour: Grey, Height: 1.73 m". `attributeIds`: attribute group => value.
     *
     * @param int[] $productIds
     *
     * @return array<int, array<int, array{id: int, name: string, attributeIds: array<int, int>}>> By product ID
     */
    private function combinations(array $productIds, int $languageId): array
    {
        $combinations = [];

        foreach ($this->connection->fetchAllAssociative(sprintf(
            'SELECT pa.id_product, pa.id_product_attribute, a.id_attribute_group, a.id_attribute, gl.public_name AS group_name, al.name AS attribute_name'
            . ' FROM %1$sproduct_attribute pa'
            . ' LEFT JOIN %1$sproduct_attribute_combination pac ON pac.id_product_attribute = pa.id_product_attribute'
            . ' LEFT JOIN %1$sattribute a ON a.id_attribute = pac.id_attribute'
            . ' LEFT JOIN %1$sattribute_lang al ON al.id_attribute = a.id_attribute AND al.id_lang = ?'
            . ' LEFT JOIN %1$sattribute_group g ON g.id_attribute_group = a.id_attribute_group'
            . ' LEFT JOIN %1$sattribute_group_lang gl ON gl.id_attribute_group = g.id_attribute_group AND gl.id_lang = ?'
            . ' WHERE pa.id_product IN (%2$s)'
            . ' ORDER BY pa.id_product, pa.id_product_attribute, g.position, g.id_attribute_group',
            $this->databasePrefix,
            $this->list($productIds)
        ), [$languageId, $languageId]) as $row) {
            $id = (int) $row['id_product_attribute'];
            $combination = &$combinations[(int) $row['id_product']][$id];
            $combination ??= ['id' => $id, 'names' => [], 'attributeIds' => []];

            if (null !== $row['id_attribute']) {
                $combination['attributeIds'][(int) $row['id_attribute_group']] = (int) $row['id_attribute'];
            }

            if ('' !== (string) $row['attribute_name']) {
                $combination['names'][] = $row['group_name'] . ': ' . $row['attribute_name'];
            }

            unset($combination);
        }

        return array_map(static fn (array $ofProduct): array => array_map(
            static fn (array $combination): array => [
                'id' => $combination['id'],
                'name' => [] === $combination['names'] ? '#' . $combination['id'] : implode(', ', $combination['names']),
                'attributeIds' => $combination['attributeIds'],
            ],
            array_values($ofProduct)
        ), $combinations);
    }

    private function select(): string
    {
        return 'SELECT p.id_product, p.reference, pl.name, ' . $this->active() . ' AS active' . $this->from()
            . " LEFT JOIN {$this->databasePrefix}product_lang pl"
            . ' ON pl.id_product = p.id_product AND pl.id_shop = p.id_shop_default AND pl.id_lang = ?';
    }

    private function from(): string
    {
        return " FROM {$this->databasePrefix}product p"
            . " LEFT JOIN {$this->databasePrefix}product_shop ps ON ps.id_product = p.id_product AND ps.id_shop = p.id_shop_default";
    }

    /**
     * PrestaShop reads the state of the product in its shop first.
     */
    private function active(): string
    {
        return 'COALESCE(ps.active, p.active)';
    }

    /**
     * @param int[] $ids
     */
    private function list(array $ids): string
    {
        return implode(', ', array_map('intval', $ids));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{id: int, name: string, reference: string, active: bool}
     */
    private function product(array $row): array
    {
        $id = (int) $row['id_product'];

        return [
            'id' => $id,
            // A name can be missing in the language of the employee.
            'name' => '' === (string) $row['name'] ? '#' . $id : (string) $row['name'],
            'reference' => (string) $row['reference'],
            'active' => (bool) $row['active'],
        ];
    }
}
