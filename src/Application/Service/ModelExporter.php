<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Service;

use DrSoftFr\Module\KitBuilder\Application\Exception\Model\MissingCatalogItemsException;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelFileNormalizer;
use DrSoftFr\Module\KitBuilder\Application\Port\CatalogReaderInterface;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;

/**
 * Makes the file of a model: its rules, and the description of everything they use in the shop.
 *
 * @phpstan-import-type Group from CatalogReaderInterface
 * @phpstan-import-type Product from CatalogReaderInterface
 * @phpstan-import-type Problem from MissingCatalogItemsException
 */
final class ModelExporter
{
    public function __construct(
        private readonly KitModelFileNormalizer $normalizer,
        private readonly ModelIdTranslator $translator,
        private readonly CatalogReaderInterface $catalog
    ) {
    }

    /**
     * @return array<string, mixed>
     *
     * @throws MissingCatalogItemsException When the shop no longer has an item: the file could not be imported
     */
    public function export(KitModel $model): array
    {
        $used = $this->usedIds($model);
        [$products, $productProblems] = $this->describeProducts($used['products'], $used['combinations']);
        [$groups, $groupProblems] = $this->describeGroups($used['groups'], $used['attributes'], $products);
        $problems = [...$productProblems, ...$groupProblems];

        return [] === $problems
            ? $this->normalizer->normalize($model, $groups, $products)
            : throw new MissingCatalogItemsException($problems);
    }

    /**
     * @return array{groups: array<int, int>, attributes: array<int, array<int, int>>, products: array<int, int>, combinations: array<int, array<int, int>>}
     *         ID => ID. Attributes by group, combinations by product
     */
    private function usedIds(KitModel $model): array
    {
        $used = ['groups' => [], 'attributes' => [], 'products' => [], 'combinations' => []];
        $this->translator->translate(
            $model,
            static function (int $id) use (&$used): int {
                return $used['groups'][$id] = $id;
            },
            static function (int $groupId, int $id) use (&$used): int {
                return $used['attributes'][$groupId][$id] = $id;
            },
            static function (int $id) use (&$used): int {
                return $used['products'][$id] = $id;
            },
            static function (int $productId, int $id) use (&$used): int {
                return $used['combinations'][$productId][$id] = $id;
            }
        );

        return $used;
    }

    /**
     * @param array<int, int> $productIds
     * @param array<int, array<int, int>> $combinationIds By product
     *
     * @return array{Product[], Problem[]} Each product has only the combinations that the model uses
     */
    private function describeProducts(array $productIds, array $combinationIds): array
    {
        $products = array_column($this->catalog->products(array_values($productIds)), null, 'id');
        $problems = [];

        foreach (array_diff_key($productIds, $products) as $id) {
            $problems[] = $this->problem(MissingCatalogItemsException::PRODUCT, $id);
        }

        foreach ($products as $productId => $product) {
            $used = $combinationIds[$productId] ?? [];
            $found = array_intersect_key(array_column($product['combinations'], null, 'id'), $used);
            $products[$productId]['combinations'] = array_values($found);

            foreach (array_diff_key($used, $found) as $id) {
                $problems[] = $this->problem(MissingCatalogItemsException::COMBINATION, $id, $productId);
            }
        }

        return [array_values($products), $problems];
    }

    /**
     * @param array<int, int> $groupIds
     * @param array<int, array<int, int>> $attributeIds By group
     * @param Product[] $products Their combinations can have attributes that the rules do not name
     *
     * @return array{Group[], Problem[]} Each group has only the attributes that the file needs
     */
    private function describeGroups(array $groupIds, array $attributeIds, array $products): array
    {
        $ofCombinations = [];

        foreach ($products as $product) {
            foreach ($product['combinations'] as $combination) {
                $ofCombinations += array_fill_keys($combination['attributeIds'], true);
            }
        }

        $catalog = array_column($this->catalog->attributeGroups(), null, 'id');
        $groups = [];
        $problems = [];

        foreach (array_diff_key($groupIds, $catalog) as $id) {
            $problems[] = $this->problem(MissingCatalogItemsException::GROUP, $id);
        }

        foreach ($catalog as $groupId => $group) {
            $used = $attributeIds[$groupId] ?? [];
            $found = array_intersect_key(array_column($group['attributes'], null, 'id'), $used + $ofCombinations);

            if (isset($groupIds[$groupId]) || [] !== $found) {
                $groups[] = ['attributes' => array_values($found)] + $group;
            }

            foreach (array_diff_key($used, $found) as $id) {
                $problems[] = $this->problem(MissingCatalogItemsException::ATTRIBUTE, $id, $groupId);
            }
        }

        return [$groups, $problems];
    }

    /**
     * An item that no longer exists has no name left, only its ID.
     *
     * @return Problem
     */
    private function problem(string $type, int $id, ?int $parentId = null): array
    {
        return ['type' => $type, 'name' => '#' . $id, 'parent' => null === $parentId ? '' : '#' . $parentId, 'ambiguous' => false];
    }
}
