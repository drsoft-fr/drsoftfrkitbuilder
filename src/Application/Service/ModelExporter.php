<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Service;

use DrSoftFr\Module\KitBuilder\Application\Exception\Model\MissingCatalogItemsException;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelFileNormalizer;
use DrSoftFr\Module\KitBuilder\Application\Port\CatalogReaderInterface;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;

/**
 * Makes the file of a model: its rules, and the description of everything they use in the shop.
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
        $groupIds = $attributeIds = $productIds = $combinationIds = [];
        $this->translator->translate(
            $model,
            static function (int $id) use (&$groupIds): int {
                return $groupIds[$id] = $id;
            },
            static function (int $groupId, int $id) use (&$attributeIds): int {
                $attributeIds[$id] = $groupId;

                return $id;
            },
            static function (int $id) use (&$productIds): int {
                return $productIds[$id] = $id;
            },
            static function (int $productId, int $id) use (&$combinationIds): int {
                $combinationIds[$id] = $productId;

                return $id;
            }
        );
        $problems = [];
        $report = static function (string $type, int $id, string $parent = '') use (&$problems): void {
            $problems[] = ['type' => $type, 'name' => '#' . $id, 'parent' => $parent, 'ambiguous' => false];
        };

        $products = array_column($this->catalog->products(array_values($productIds)), null, 'id');

        foreach (array_diff_key($productIds, $products) as $id) {
            $report(MissingCatalogItemsException::PRODUCT, $id);
        }

        $componentAttributeIds = [];

        foreach ($products as $productId => $product) {
            $used = array_keys($combinationIds, $productId, true);
            $products[$productId]['combinations'] = array_values(array_filter(
                $product['combinations'],
                static fn (array $combination): bool => in_array($combination['id'], $used, true)
            ));

            foreach (array_diff($used, array_column($products[$productId]['combinations'], 'id')) as $id) {
                $report(MissingCatalogItemsException::COMBINATION, $id, '#' . $productId);
            }

            array_push($componentAttributeIds, ...array_merge(...array_column($products[$productId]['combinations'], 'attributeIds')));
        }

        $componentAttributeIds = array_fill_keys($componentAttributeIds, true);
        $groups = [];

        foreach ($this->catalog->attributeGroups() as $group) {
            $groupId = $group['id'];
            $group['attributes'] = array_values(array_filter(
                $group['attributes'],
                static fn (array $attribute): bool => $groupId === ($attributeIds[$attribute['id']] ?? null)
                    || isset($componentAttributeIds[$attribute['id']])
            ));

            if (isset($groupIds[$groupId]) || [] !== $group['attributes']) {
                $groups[$groupId] = $group;
            }
        }

        foreach (array_diff_key($groupIds, $groups) as $id) {
            $report(MissingCatalogItemsException::GROUP, $id);
        }

        foreach ($attributeIds as $id => $groupId) {
            if (isset($groups[$groupId]) && !in_array($id, array_column($groups[$groupId]['attributes'], 'id'), true)) {
                $report(MissingCatalogItemsException::ATTRIBUTE, $id, '#' . $groupId);
            }
        }

        return [] === $problems
            ? $this->normalizer->normalize($model, array_values($groups), array_values($products))
            : throw new MissingCatalogItemsException($problems);
    }
}
