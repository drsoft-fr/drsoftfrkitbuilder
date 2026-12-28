<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelNormalizer;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\TableNames;

/**
 * Stores a model in its tables: columns for what the database can constrain, JSON for the rest.
 * Both come from the same normalized form.
 */
final class KitModelRepository implements KitModelRepositoryInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $databasePrefix,
        private readonly KitModelNormalizer $normalizer
    ) {
    }

    public function find(int $id): ?KitModel
    {
        // One transaction: all the queries see the same version of the model.
        return $this->connection->transactional(fn (): ?KitModel => $this->read($id));
    }

    public function save(KitModel $model, ?int $employeeId): KitModel
    {
        return $this->connection->transactional(function () use ($model, $employeeId): KitModel {
            $data = $this->normalizer->normalize($model);
            $now = date('Y-m-d H:i:s');

            // First write of the transaction: it locks the model until the end of the save.
            $id = null === $model->id ? $this->insertModel($data, $now) : $this->updateModel($model, $data, $now);
            $this->replaceChildren($id, $data);
            $revision = $this->addRevision($id, $data, $employeeId, $now);

            return $model->savedAs($id, $revision, null === $model->id ? 0 : $model->lockVersion + 1);
        });
    }

    private function read(int $id): ?KitModel
    {
        $row = $this->connection->fetchAssociative(
            sprintf('SELECT * FROM %s WHERE id = ?', $this->table(TableNames::MODEL)),
            [$id]
        );

        if (false === $row) {
            return null;
        }

        $values = [];

        foreach ($this->connection->fetchAllAssociative(sprintf(
            'SELECT v.* FROM %s v INNER JOIN %s o ON o.id = v.id_model_option WHERE o.id_model = ? ORDER BY v.position',
            $this->table(TableNames::MODEL_OPTION_VALUE),
            $this->table(TableNames::MODEL_OPTION)
        ), [$id]) as $value) {
            $values[(int) $value['id_model_option']][] = [
                'attributeId' => (int) $value['id_attribute'],
                'code' => (string) $value['code'],
            ];
        }

        // The settings column holds the keys "settings" and "exclusions".
        $data = $this->decode($row['settings']) + [
            'name' => (string) $row['name'],
            'description' => (string) $row['description'],
            'active' => (bool) $row['active'],
            'options' => array_map(static fn (array $option): array => [
                'attributeGroupId' => (int) $option['id_attribute_group'],
                'defaultAttributeId' => (int) $option['default_id_attribute'],
                'values' => $values[(int) $option['id']] ?? [],
            ], $this->children(TableNames::MODEL_OPTION, $id)),
            'parameters' => array_map(static fn (array $parameter): array => [
                'code' => (string) $parameter['code'],
                'label' => (string) $parameter['label'],
                'unit' => null === $parameter['unit'] ? null : (string) $parameter['unit'],
                'defaultValue' => (string) $parameter['default_value'],
            ], $this->children(TableNames::MODEL_PARAMETER, $id)),
            'lines' => array_map(fn (array $line): array => [
                'code' => (string) $line['code'],
                'label' => (string) $line['label'],
                'active' => (bool) $line['active'],
                'resolver' => $this->decode($line['resolver']),
                'quantityFormula' => (string) $line['quantity_formula'],
                'condition' => null === $line['line_condition'] ? null : $this->decode($line['line_condition']),
                'mapping' => null === $line['attribute_mapping'] ? [] : $this->decode($line['attribute_mapping']),
            ], $this->children(TableNames::MODEL_LINE, $id)),
        ];

        return $this->normalizer->denormalize($data, $id, $this->lastRevision($id), (int) $row['lock_version']);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function insertModel(array $data, string $now): int
    {
        $this->connection->insert($this->table(TableNames::MODEL), $this->modelRow($data, $now) + ['date_add' => $now]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function updateModel(KitModel $model, array $data, string $now): int
    {
        $id = (int) $model->id;
        $updated = $this->connection->update(
            $this->table(TableNames::MODEL),
            $this->modelRow($data, $now) + ['lock_version' => $model->lockVersion + 1],
            ['id' => $id, 'lock_version' => $model->lockVersion]
        );

        if (1 !== (int) $updated) {
            throw ModelChangedException::forModel($id);
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function modelRow(array $data, string $now): array
    {
        return [
            'name' => $data['name'],
            'description' => $data['description'],
            'settings' => $this->encode(['settings' => $data['settings'], 'exclusions' => $data['exclusions']]),
            'active' => (int) $data['active'],
            'date_upd' => $now,
        ];
    }

    /**
     * Nothing refers to the IDs of these rows: replacing them is simpler than comparing them.
     *
     * @param array<string, mixed> $data
     */
    private function replaceChildren(int $id, array $data): void
    {
        // The option values follow their option (ON DELETE CASCADE).
        foreach ([TableNames::MODEL_OPTION, TableNames::MODEL_PARAMETER, TableNames::MODEL_LINE] as $table) {
            $this->connection->delete($this->table($table), ['id_model' => $id]);
        }

        foreach ($data['options'] as $position => $option) {
            $this->connection->insert($this->table(TableNames::MODEL_OPTION), [
                'id_model' => $id,
                'id_attribute_group' => $option['attributeGroupId'],
                'default_id_attribute' => $option['defaultAttributeId'],
                'position' => $position,
            ]);
            $optionId = (int) $this->connection->lastInsertId();

            foreach ($option['values'] as $valuePosition => $value) {
                $this->connection->insert($this->table(TableNames::MODEL_OPTION_VALUE), [
                    'id_model_option' => $optionId,
                    'id_attribute' => $value['attributeId'],
                    'code' => $value['code'],
                    'position' => $valuePosition,
                ]);
            }
        }

        foreach ($data['parameters'] as $position => $parameter) {
            $this->connection->insert($this->table(TableNames::MODEL_PARAMETER), [
                'id_model' => $id,
                'code' => $parameter['code'],
                'label' => $parameter['label'],
                'unit' => $parameter['unit'],
                'default_value' => $parameter['defaultValue'],
                'position' => $position,
            ]);
        }

        foreach ($data['lines'] as $position => $line) {
            $this->connection->insert($this->table(TableNames::MODEL_LINE), [
                'id_model' => $id,
                'code' => $line['code'],
                'label' => $line['label'],
                'position' => $position,
                'resolver' => $this->encode($line['resolver']),
                'quantity_formula' => $line['quantityFormula'],
                'line_condition' => null === $line['condition'] ? null : $this->encode($line['condition']),
                'attribute_mapping' => [] === $line['mapping'] ? null : $this->encode($line['mapping']),
                'active' => (int) $line['active'],
            ]);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function addRevision(int $id, array $data, ?int $employeeId, string $now): int
    {
        $revision = $this->lastRevision($id) + 1;
        $this->connection->insert($this->table(TableNames::MODEL_REVISION), [
            'id_model' => $id,
            'revision' => $revision,
            'snapshot' => $this->encode($data),
            'id_employee' => $employeeId,
            'date_add' => $now,
        ]);

        return $revision;
    }

    private function lastRevision(int $id): int
    {
        return (int) $this->connection->fetchOne(
            sprintf('SELECT MAX(revision) FROM %s WHERE id_model = ?', $this->table(TableNames::MODEL_REVISION)),
            [$id]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function children(string $table, int $id): array
    {
        return $this->connection->fetchAllAssociative(
            sprintf('SELECT * FROM %s WHERE id_model = ? ORDER BY position', $this->table($table)),
            [$id]
        );
    }

    private function table(string $name): string
    {
        return $this->databasePrefix . $name;
    }

    private function encode(mixed $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<mixed>
     */
    private function decode(mixed $json): array
    {
        return (array) json_decode((string) $json, true, 32, JSON_THROW_ON_ERROR);
    }
}
