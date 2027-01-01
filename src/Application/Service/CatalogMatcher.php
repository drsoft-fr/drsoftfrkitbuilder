<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Service;

use DrSoftFr\Module\KitBuilder\Application\Exception\Model\MissingCatalogItemsException;
use DrSoftFr\Module\KitBuilder\Application\Port\CatalogReaderInterface;

/**
 * Finds in this shop the items that an exported file describes (specification §9.6). Never by their ID
 * alone: in another shop, the same ID is something else. A doubt is reported, never guessed.
 *
 * @phpstan-import-type Group from CatalogReaderInterface
 * @phpstan-import-type Product from CatalogReaderInterface
 * @phpstan-import-type Problem from MissingCatalogItemsException
 */
final class CatalogMatcher
{
    public function __construct(private readonly CatalogReaderInterface $catalog)
    {
    }

    /**
     * @param Group[] $groups
     * @param Product[] $products Their combinations use attributes of these groups
     *
     * @return array{groups: array<int, int>, attributes: array<int, array<int, int>>, products: array<int, int>, combinations: array<int, array<int, int>>}
     *         ID in the file => ID in the shop. Attributes by group, combinations by product (IDs of the file)
     *
     * @throws MissingCatalogItemsException With all the problems at once
     */
    public function match(array $groups, array $products): array
    {
        [$groupIds, $attributeIds, $groupProblems] = $this->matchGroups($groups);
        [$productIds, $combinationIds, $productProblems] = $this->matchProducts($products, $groups, $attributeIds);
        $problems = [...$groupProblems, ...$productProblems];

        return [] === $problems
            ? ['groups' => $groupIds, 'attributes' => $attributeIds, 'products' => $productIds, 'combinations' => $combinationIds]
            : throw new MissingCatalogItemsException($problems);
    }

    /**
     * @param Group[] $groups
     *
     * @return array{array<int, int>, array<int, array<int, int>>, Problem[]} Group IDs, attribute IDs, problems
     */
    private function matchGroups(array $groups): array
    {
        $groupIds = $attributeIds = $problems = [];

        foreach ($this->pair($groups, $this->catalog->attributeGroups(), $this->sameName(...)) as $index => $found) {
            $group = $groups[$index];

            if (!is_array($found)) {
                $problems[] = $this->problem(MissingCatalogItemsException::GROUP, $this->name($group), '', $found);

                continue;
            }

            $groupIds[$group['id']] = $found['id'];
            $attributeIds[$group['id']] = [];

            foreach ($this->pair($group['attributes'], $found['attributes'], $this->sameName(...)) as $position => $foundAttribute) {
                $attribute = $group['attributes'][$position];

                if (is_array($foundAttribute)) {
                    $attributeIds[$group['id']][$attribute['id']] = $foundAttribute['id'];
                } else {
                    $problems[] = $this->problem(MissingCatalogItemsException::ATTRIBUTE, $this->name($attribute), $this->name($group), $foundAttribute);
                }
            }
        }

        return [$groupIds, $attributeIds, $problems];
    }

    /**
     * @param Product[] $products
     * @param Group[] $groups
     * @param array<int, array<int, int>> $attributeIds Those that were found, by group
     *
     * @return array{array<int, int>, array<int, array<int, int>>, Problem[]} Product IDs, combination IDs, problems
     */
    private function matchProducts(array $products, array $groups, array $attributeIds): array
    {
        $productIds = $combinationIds = $problems = [];
        // An attribute is in one group only: the group does not matter any more.
        $allAttributeIds = array_replace([], ...$attributeIds);
        $attributeNames = [];

        foreach ($groups as $group) {
            foreach ($group['attributes'] as $attribute) {
                $attributeNames[$attribute['id']] = $this->name($attribute);
            }
        }

        foreach ($this->pair($products, $this->candidates($products), $this->sameProduct(...)) as $index => $found) {
            $product = $products[$index];

            if (!is_array($found)) {
                $problems[] = $this->problem(MissingCatalogItemsException::PRODUCT, $this->name($product), $product['reference'], $found);

                continue;
            }

            $productIds[$product['id']] = $found['id'];
            $combinationIds[$product['id']] = [];

            foreach ($this->pairCombinations($product['combinations'], $found['combinations'], $allAttributeIds) as $position => $foundCombination) {
                $combination = $product['combinations'][$position];

                if (is_array($foundCombination)) {
                    $combinationIds[$product['id']][$combination['id']] = $foundCombination['id'];

                    continue;
                }

                $names = array_map(static fn (int $id): string => $attributeNames[$id], $combination['attributeIds']);
                $problems[] = $this->problem(
                    MissingCatalogItemsException::COMBINATION,
                    [] === $names ? '#' . $combination['id'] : implode(', ', $names),
                    $this->name($product),
                    $foundCombination
                );
            }
        }

        return [$productIds, $combinationIds, $problems];
    }

    /**
     * Same result as pair(). The combinations of an attribute already reported are left out: they cannot
     * be looked for.
     *
     * @param array<int, array{id: int, attributeIds: int[]}> $wanted
     * @param array<int, array{id: int, attributeIds: int[]}> $candidates
     * @param array<int, int> $attributeIds
     *
     * @return array<int, array<string, mixed>|bool>
     */
    private function pairCombinations(array $wanted, array $candidates, array $attributeIds): array
    {
        $sorted = static function (array $combination): array {
            sort($combination['attributeIds']);

            return $combination;
        };
        $translated = [];

        foreach ($wanted as $position => $combination) {
            $known = array_intersect_key($attributeIds, array_flip($combination['attributeIds']));

            if (count($known) === count($combination['attributeIds'])) {
                $translated[$position] = $sorted(['attributeIds' => array_values($known)] + $combination);
            }
        }

        return $this->pair(
            $translated,
            array_map($sorted, $candidates),
            static fn (array $combination, array $candidate): bool => $combination['attributeIds'] === $candidate['attributeIds']
        );
    }

    /**
     * For each item of the file: the item of the shop, or whether several ones match (true) or none
     * (false). Two items of the file are never the same one in the shop: their rules would be mixed.
     *
     * @param array<int, array<string, mixed>> $wanted
     * @param array<int, array<string, mixed>> $candidates
     * @param callable(array<string, mixed>, array<string, mixed>): bool $same
     *
     * @return array<int, array<string, mixed>|bool> With the keys of $wanted
     */
    private function pair(array $wanted, array $candidates, callable $same): array
    {
        $pairs = [];

        foreach ($wanted as $index => $item) {
            $matches = array_values(array_filter($candidates, static fn (array $candidate): bool => $same($item, $candidate)));

            if (count($matches) > 1) {
                // Same shop: one of them is the exported item itself.
                $itself = array_values(array_filter($matches, fn (array $match): bool => $this->isItself($item, $match)));
                $matches = 1 === count($itself) ? $itself : $matches;
            }

            $pairs[$index] = 1 === count($matches) ? $matches[0] : [] !== $matches;
        }

        $uses = array_count_values(array_column(array_filter($pairs, 'is_array'), 'id'));

        return array_map(static fn (array|bool $pair): array|bool => is_array($pair) && $uses[$pair['id']] > 1 ? true : $pair, $pairs);
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $candidate
     */
    private function isItself(array $item, array $candidate): bool
    {
        return $item['id'] === $candidate['id']
            && ($item['reference'] ?? '') === ($candidate['reference'] ?? '')
            && $this->sortedNames($item) === $this->sortedNames($candidate);
    }

    /**
     * The order of the languages depends on the default one of the shop.
     *
     * @param array<string, mixed> $item A combination has no name
     *
     * @return array<string, string>
     */
    private function sortedNames(array $item): array
    {
        $names = $item['names'] ?? [];
        ksort($names);

        return $names;
    }

    /**
     * Compared in one language: the default one of the shop, or else the next one that both have.
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $candidate
     */
    private function sameName(array $item, array $candidate): bool
    {
        foreach ($candidate['names'] as $language => $name) {
            if (isset($item['names'][$language])) {
                return $this->simplify($item['names'][$language]) === $this->simplify($name);
            }
        }

        return false;
    }

    /**
     * The name of a product that has a reference is not looked at: a product with the same name could be
     * another component.
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $candidate
     */
    private function sameProduct(array $item, array $candidate): bool
    {
        $reference = $this->simplify($item['reference']);

        return '' === $reference ? $this->sameName($item, $candidate) : $reference === $this->simplify($candidate['reference']);
    }

    /**
     * @param Product[] $products
     *
     * @return Product[]
     */
    private function candidates(array $products): array
    {
        $references = [];
        $names = [];

        foreach ($products as $product) {
            if ('' === trim($product['reference'])) {
                array_push($names, ...array_values($product['names']));
            } else {
                $references[] = $product['reference'];
            }
        }

        return $this->catalog->findProducts(array_values(array_unique($references)), array_values(array_unique($names)));
    }

    /**
     * @return Problem
     */
    private function problem(string $type, string $name, string $parent, bool $ambiguous): array
    {
        return ['type' => $type, 'name' => $name, 'parent' => $parent, 'ambiguous' => $ambiguous];
    }

    private function simplify(string $text): string
    {
        return mb_strtolower(trim($text));
    }

    /**
     * @param array<string, mixed> $item
     */
    private function name(array $item): string
    {
        return array_values($item['names'])[0] ?? '#' . $item['id'];
    }
}
