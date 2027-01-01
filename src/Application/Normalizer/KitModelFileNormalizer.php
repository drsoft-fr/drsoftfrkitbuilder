<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Normalizer;

use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelDataException;
use DrSoftFr\Module\KitBuilder\Application\Port\CatalogReaderInterface;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use stdClass;

/**
 * JSON form of an exported model (specification §9.6): the model with the IDs of its shop, and the
 * description of the items that have these IDs.
 *
 * @phpstan-import-type Group from CatalogReaderInterface
 * @phpstan-import-type Product from CatalogReaderInterface
 */
final class KitModelFileNormalizer
{
    private const FORMAT = 'drsoftfrkitbuilder-model';

    /**
     * To be raised when the file, or the JSON form of a model, changes: older files must then be converted.
     */
    private const VERSION = 1;

    public function __construct(private readonly KitModelNormalizer $models)
    {
    }

    /**
     * @param Group[] $groups
     * @param Product[] $products
     *
     * @return array<string, mixed>
     */
    public function normalize(KitModel $model, array $groups, array $products): array
    {
        // An empty PHP array would become the JSON list [].
        $names = static fn (array $item): array => ['names' => [] === $item['names'] ? new stdClass() : $item['names']] + $item;

        return [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'model' => $this->models->normalize($model),
            'attributeGroups' => array_map(
                static fn (array $group): array => ['attributes' => array_map($names, $group['attributes'])] + $names($group),
                $groups
            ),
            'products' => array_map($names, $products),
        ];
    }

    /**
     * @return array{model: KitModel, attributeGroups: Group[], products: Product[]}
     *
     * @throws InvalidModelDataException
     */
    public function denormalize(mixed $data): array
    {
        return DataReader::read($data, function (DataReader $file): array {
            // Read first: the rest of another file would give a misleading problem.
            if (self::FORMAT !== $file->string('format')) {
                throw $file->error('format', 'not a kit model');
            }

            if (self::VERSION !== $file->int('version')) {
                throw $file->error('version', 'unknown version');
            }

            $groups = $this->unique($file, 'attributeGroups', fn (DataReader $group): array => [
                'id' => $group->id('id'),
                'names' => $group->texts('names'),
                'attributes' => $this->unique($group, 'attributes', static fn (DataReader $attribute): array => [
                    'id' => $attribute->id('id'),
                    'names' => $attribute->texts('names'),
                ]),
            ]);
            $attributeIds = array_merge(...array_map(static fn (array $group): array => array_column($group['attributes'], 'id'), $groups));

            if (count($attributeIds) !== count(array_unique($attributeIds))) {
                throw $file->error('attributeGroups', 'the same attribute is in two groups');
            }

            return [
                'model' => $file->object('model', $this->models->read(...)),
                'attributeGroups' => $groups,
                'products' => $this->unique($file, 'products', fn (DataReader $product): array => [
                    'id' => $product->id('id'),
                    'reference' => $product->string('reference'),
                    'names' => $product->texts('names'),
                    'combinations' => $this->unique($product, 'combinations', static function (DataReader $combination) use ($attributeIds): array {
                        $ids = $combination->ids('attributeIds');

                        return [
                            'id' => $combination->id('id'),
                            'attributeIds' => [] === array_diff($ids, $attributeIds)
                                ? $ids
                                : throw $combination->error('attributeIds', 'an attribute is not described in the file'),
                        ];
                    }),
                ]),
            ];
        });
    }

    /**
     * @param callable(DataReader): array<string, mixed> $build
     *
     * @return array<int, array<string, mixed>>
     */
    private function unique(DataReader $reader, string $key, callable $build): array
    {
        $items = $reader->objects($key, $build);
        $ids = array_column($items, 'id');

        return count($ids) === count(array_unique($ids)) ? $items : throw $reader->error($key, 'the same ID is used twice');
    }
}
