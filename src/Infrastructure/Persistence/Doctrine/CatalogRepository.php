<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;
use DrSoftFr\Module\KitBuilder\Application\Port\CatalogReaderInterface;

/**
 * Describes attributes and products in every language, for the export and the import of the models.
 */
final class CatalogRepository implements CatalogReaderInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $databasePrefix
    ) {
    }

    public function attributeGroups(): array
    {
        $groups = [];

        foreach ($this->rows('SELECT id_attribute_group AS id FROM %1$sattribute_group ORDER BY position, id_attribute_group') as $row) {
            $groups[(int) $row['id']] = ['id' => (int) $row['id'], 'names' => [], 'attributes' => []];
        }

        foreach ($this->names('SELECT id_attribute_group AS id, id_lang, name FROM %1$sattribute_group_lang') as $id => $names) {
            if (isset($groups[$id])) {
                $groups[$id]['names'] = $names;
            }
        }

        $names = $this->names('SELECT id_attribute AS id, id_lang, name FROM %1$sattribute_lang');

        foreach ($this->rows('SELECT id_attribute AS id, id_attribute_group FROM %1$sattribute ORDER BY position, id_attribute') as $row) {
            if (isset($groups[(int) $row['id_attribute_group']])) {
                $groups[(int) $row['id_attribute_group']]['attributes'][] = ['id' => (int) $row['id'], 'names' => $names[(int) $row['id']] ?? []];
            }
        }

        return array_values($groups);
    }

    public function products(array $ids): array
    {
        return [] === $ids ? [] : $this->describe('p.id_product IN (' . $this->marks($ids) . ')', $ids);
    }

    public function findProducts(array $references, array $names): array
    {
        $conditions = [];

        if ([] !== $references) {
            $conditions[] = 'p.reference IN (' . $this->marks($references) . ')';
        }

        if ([] !== $names) {
            $conditions[] = 'p.id_product IN (SELECT id_product FROM ' . $this->databasePrefix . 'product_lang WHERE name IN (' . $this->marks($names) . '))';
        }

        return [] === $conditions ? [] : $this->describe('(' . implode(' OR ', $conditions) . ')', [...$references, ...$names]);
    }

    /**
     * @param array<int, int|string> $parameters
     *
     * @return array<int, array{id: int, reference: string, names: array<string, string>, combinations: array<int, array{id: int, attributeIds: int[]}>}>
     */
    private function describe(string $condition, array $parameters): array
    {
        $products = [];

        // `state`: a product being created is not finished yet.
        foreach ($this->rows("SELECT p.id_product AS id, p.reference FROM %1\$sproduct p WHERE p.state = 1 AND $condition ORDER BY p.id_product", $parameters) as $row) {
            $products[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'reference' => (string) $row['reference'],
                'names' => [],
                'combinations' => [],
            ];
        }

        if ([] === $products) {
            return [];
        }

        $ids = array_keys($products);

        foreach ($this->names(
            'SELECT pl.id_product AS id, pl.id_lang, pl.name FROM %1$sproduct_lang pl'
            . ' INNER JOIN %1$sproduct p ON p.id_product = pl.id_product AND p.id_shop_default = pl.id_shop'
            . ' WHERE p.id_product IN (' . $this->marks($ids) . ')',
            $ids
        ) as $id => $names) {
            $products[$id]['names'] = $names;
        }

        $combinations = [];

        foreach ($this->rows(
            'SELECT pa.id_product, pa.id_product_attribute AS id, a.id_attribute FROM %1$sproduct_attribute pa'
            . ' LEFT JOIN %1$sproduct_attribute_combination pac ON pac.id_product_attribute = pa.id_product_attribute'
            . ' LEFT JOIN %1$sattribute a ON a.id_attribute = pac.id_attribute'
            . ' WHERE pa.id_product IN (' . $this->marks($ids) . ') ORDER BY pa.id_product_attribute, a.id_attribute',
            $ids
        ) as $row) {
            $combinations[(int) $row['id_product']][(int) $row['id']] ??= ['id' => (int) $row['id'], 'attributeIds' => []];

            if (null !== $row['id_attribute']) {
                $combinations[(int) $row['id_product']][(int) $row['id']]['attributeIds'][] = (int) $row['id_attribute'];
            }
        }

        foreach ($combinations as $id => $ofProduct) {
            $products[$id]['combinations'] = array_values($ofProduct);
        }

        return array_values($products);
    }

    /**
     * @param string $sql Gives the columns id, id_lang and name
     * @param array<int, int|string> $parameters
     *
     * @return array<int, array<string, string>> ID => ISO code => name, the default language of the shop first
     */
    private function names(string $sql, array $parameters = []): array
    {
        $names = [];

        foreach ($this->rows(
            "SELECT n.id, l.iso_code, n.name FROM ($sql) n INNER JOIN %1\$slang l ON l.id_lang = n.id_lang"
            . ' ORDER BY CASE WHEN l.id_lang = (SELECT MAX(value) FROM %1$sconfiguration'
            . " WHERE name = 'PS_LANG_DEFAULT' AND id_shop IS NULL AND id_shop_group IS NULL) THEN 0 ELSE 1 END, l.id_lang",
            $parameters
        ) as $row) {
            if ('' !== trim((string) $row['name'])) {
                $names[(int) $row['id']][(string) $row['iso_code']] = (string) $row['name'];
            }
        }

        return $names;
    }

    /**
     * @param array<int, int|string> $parameters
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows(string $sql, array $parameters = []): array
    {
        return $this->connection->fetchAllAssociative(sprintf($sql, $this->databasePrefix), $parameters);
    }

    /**
     * @param array<int, int|string> $values
     */
    private function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }
}
