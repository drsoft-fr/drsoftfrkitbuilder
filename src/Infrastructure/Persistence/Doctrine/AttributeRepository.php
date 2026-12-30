<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;
use DrSoftFr\Module\KitBuilder\Application\Port\AttributeCheckerInterface;

/**
 * Reads the attribute groups of the shop, never writes them (specification §5.1).
 */
final class AttributeRepository implements AttributeCheckerInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $databasePrefix
    ) {
    }

    public function attributeIds(array $groupIds): array
    {
        if ([] === $groupIds) {
            return [];
        }

        $ids = [];

        foreach ($this->connection->fetchAllAssociative(sprintf(
            'SELECT g.id_attribute_group, a.id_attribute FROM %1$sattribute_group g'
            . ' LEFT JOIN %1$sattribute a ON a.id_attribute_group = g.id_attribute_group'
            . ' WHERE g.id_attribute_group IN (%2$s)',
            $this->databasePrefix,
            implode(', ', array_map('intval', $groupIds))
        )) as $row) {
            $ids[(int) $row['id_attribute_group']] ??= [];

            if (null !== $row['id_attribute']) {
                $ids[(int) $row['id_attribute_group']][] = (int) $row['id_attribute'];
            }
        }

        return $ids;
    }

    /**
     * All the groups with their attributes, in the order of the shop. They have their public name, with
     * the internal one when several groups have the same.
     *
     * @return array<int, array{id: int, name: string, attributes: array<int, array{id: int, name: string}>}>
     */
    public function groups(int $languageId): array
    {
        $groups = [];
        $internalNames = [];

        foreach ($this->connection->fetchAllAssociative(sprintf(
            'SELECT g.id_attribute_group, gl.public_name, gl.name AS internal_name, a.id_attribute, al.name AS attribute_name'
            . ' FROM %1$sattribute_group g'
            . ' LEFT JOIN %1$sattribute_group_lang gl ON gl.id_attribute_group = g.id_attribute_group AND gl.id_lang = ?'
            . ' LEFT JOIN %1$sattribute a ON a.id_attribute_group = g.id_attribute_group'
            . ' LEFT JOIN %1$sattribute_lang al ON al.id_attribute = a.id_attribute AND al.id_lang = ?'
            . ' ORDER BY g.position, g.id_attribute_group, a.position, a.id_attribute',
            $this->databasePrefix
        ), [$languageId, $languageId]) as $row) {
            $id = (int) $row['id_attribute_group'];
            $internalNames[$id] = (string) $row['internal_name'];
            $groups[$id] ??= [
                'id' => $id,
                'name' => $this->name('' === (string) $row['public_name'] ? $row['internal_name'] : $row['public_name'], $id),
                'attributes' => [],
            ];

            if (null !== $row['id_attribute']) {
                $attributeId = (int) $row['id_attribute'];
                $groups[$id]['attributes'][] = ['id' => $attributeId, 'name' => $this->name($row['attribute_name'], $attributeId)];
            }
        }

        $uses = array_count_values(array_map(static fn (array $group): string => mb_strtolower($group['name']), $groups));

        return array_values(array_map(static function (array $group) use ($uses, $internalNames): array {
            $internalName = $internalNames[$group['id']];

            if ($uses[mb_strtolower($group['name'])] > 1 && !in_array($internalName, ['', $group['name']], true)) {
                $group['name'] .= " ($internalName)";
            }

            return $group;
        }, $groups));
    }

    /**
     * A name can be missing in the language of the employee.
     */
    private function name(mixed $name, int $id): string
    {
        return '' === (string) $name ? '#' . $id : (string) $name;
    }
}
