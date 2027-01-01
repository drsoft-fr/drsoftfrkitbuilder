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
        $ids = ['groups' => [], 'attributes' => [], 'products' => [], 'combinations' => []];
        $problems = [];
        $report = static function (string $type, string $name, string $parent, bool $ambiguous) use (&$problems): void {
            $problems[] = ['type' => $type, 'name' => $name, 'parent' => $parent, 'ambiguous' => $ambiguous];
        };

        $found = $this->pair($groups, $this->catalog->attributeGroups(), $this->sameName(...));
        $allAttributes = [];
        $attributeNames = [];

        foreach ($groups as $index => $group) {
            $attributeNames += array_combine(array_column($group['attributes'], 'id'), array_map($this->name(...), $group['attributes']));

            if (!is_array($found[$index])) {
                $report(MissingCatalogItemsException::GROUP, $this->name($group), '', $found[$index]);

                continue;
            }

            $ids['groups'][$group['id']] = $found[$index]['id'];
            $ids['attributes'][$group['id']] = [];

            foreach ($this->pair($group['attributes'], $found[$index]['attributes'], $this->sameName(...)) as $position => $attribute) {
                $wanted = $group['attributes'][$position];

                if (is_array($attribute)) {
                    $ids['attributes'][$group['id']][$wanted['id']] = $allAttributes[$wanted['id']] = $attribute['id'];
                } else {
                    $report(MissingCatalogItemsException::ATTRIBUTE, $this->name($wanted), $this->name($group), $attribute);
                }
            }
        }

        foreach ($this->pair($products, $this->candidates($products), $this->sameProduct(...)) as $index => $product) {
            $wanted = $products[$index];

            if (!is_array($product)) {
                $report(MissingCatalogItemsException::PRODUCT, $this->name($wanted), $wanted['reference'], $product);

                continue;
            }

            $ids['products'][$wanted['id']] = $product['id'];
            $ids['combinations'][$wanted['id']] = [];
            // The combinations of an attribute already reported cannot be looked for.
            $combinations = array_filter(
                $wanted['combinations'],
                static fn (array $combination): bool => [] === array_diff($combination['attributeIds'], array_keys($allAttributes))
            );
            $sameAttributes = static function (array $combination, array $candidate) use ($allAttributes): bool {
                $expected = array_map(static fn (int $id): int => $allAttributes[$id], $combination['attributeIds']);
                sort($expected);
                sort($candidate['attributeIds']);

                return $expected === $candidate['attributeIds'];
            };

            foreach ($this->pair($combinations, $product['combinations'], $sameAttributes) as $position => $combination) {
                $wantedCombination = $combinations[$position];

                if (is_array($combination)) {
                    $ids['combinations'][$wanted['id']][$wantedCombination['id']] = $combination['id'];

                    continue;
                }

                $names = array_map(static fn (int $id): string => $attributeNames[$id], $wantedCombination['attributeIds']);
                $report(
                    MissingCatalogItemsException::COMBINATION,
                    [] === $names ? '#' . $wantedCombination['id'] : implode(', ', $names),
                    $this->name($wanted),
                    $combination
                );
            }
        }

        return [] === $problems ? $ids : throw new MissingCatalogItemsException($problems);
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
            // Not the order of the languages, which depends on the default one.
            && ($item['names'] ?? []) == ($candidate['names'] ?? []);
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
