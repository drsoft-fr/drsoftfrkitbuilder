<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelDataException;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelNormalizer;
use DrSoftFr\Module\KitBuilder\Application\Port\KitModelReaderInterface;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\DamagedModelException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelInUseException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit\KitStatus;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\DeletedModel;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\TableNames;
use JsonException;

/**
 * Stores a model in its tables: columns for what the database can constrain, JSON for the rest.
 * Both come from the same normalized form.
 */
final class KitModelRepository implements KitModelRepositoryInterface, KitModelReaderInterface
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
        try {
            return $this->connection->transactional(fn (): ?KitModel => $this->read($id));
        } catch (InvalidModelDataException|JsonException $e) {
            throw DamagedModelException::forModel($id, $e);
        }
    }

    public function save(KitModel $model, ?int $employeeId, ?string $creationKey = null): KitModel
    {
        $data = $this->normalizer->normalize($model);
        $write = fn (): KitModel => null === $model->id
            ? $this->createOnce($model, $data, $employeeId, $creationKey)
            : $this->replace($model, $model->id, $data, $employeeId);

        try {
            try {
                return $this->connection->transactional($write);
            } catch (UniqueConstraintViolationException $e) {
                if (null !== $model->id || null === $creationKey) {
                    throw $e;
                }

                // The same creation arrived twice at the same moment, and the other one won: its model
                // can be read now. Any other duplicate gives the same error again.
                return $this->connection->transactional($write);
            }
        } catch (RetryableException $e) {
            // Deadlock or lock timeout: the database undid the whole transaction.
            throw ModelBusyException::because($e);
        }
    }

    public function delete(int $id): DeletedModel
    {
        try {
            return $this->connection->transactional(fn (): DeletedModel => $this->remove($id));
        } catch (ForeignKeyConstraintViolationException $e) {
            throw ModelInUseException::forModel($id, $e);
        } catch (RetryableException $e) {
            throw ModelBusyException::because($e);
        }
    }

    public function activeModels(): array
    {
        $names = $this->connection->fetchAllKeyValue(
            sprintf('SELECT id, name FROM %s WHERE active = 1 ORDER BY name, id', $this->table(TableNames::MODEL))
        );

        return array_map('strval', $names);
    }

    public function modelsUsing(int $productId): array
    {
        $names = [];

        foreach ($this->connection->fetchAllAssociative(sprintf(
            'SELECT m.id, m.name, l.resolver FROM %s l INNER JOIN %s m ON m.id = l.id_model WHERE l.active = 1 ORDER BY m.name, m.id',
            $this->table(TableNames::MODEL_LINE),
            $this->table(TableNames::MODEL)
        )) as $row) {
            // Not strict: a damaged model must not prevent the others from being used.
            $resolver = (array) json_decode((string) $row['resolver'], true);
            array_walk_recursive($resolver, static function (mixed $value, int|string $key) use ($productId, $row, &$names): void {
                if ('productId' === $key && $productId === $value) {
                    $names[(int) $row['id']] = (string) $row['name'];
                }
            });
        }

        return array_values($names);
    }

    private function remove(int $id): DeletedModel
    {
        $name = $this->connection->fetchOne(
            sprintf('SELECT name FROM %s WHERE id = ?', $this->table(TableNames::MODEL)),
            [$id]
        );
        $deleted = new DeletedModel($id, (string) $name, $this->lastRevision($id));

        // The kits table refuses it (foreign key), even when a kit is attached at the same moment:
        // counting the kits first would not be enough. The other tables follow the model.
        if (0 === (int) $this->connection->delete($this->table(TableNames::MODEL), ['id' => $id])) {
            throw ModelNotFoundException::forModel($id);
        }

        return $deleted;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createOnce(KitModel $model, array $data, ?int $employeeId, ?string $creationKey): KitModel
    {
        $id = null === $creationKey ? false : $this->connection->fetchOne(
            sprintf('SELECT id FROM %s WHERE creation_key = ?', $this->table(TableNames::MODEL)),
            [$creationKey]
        );

        // Already created: the user did not see it, and may have changed something since. Refused, like
        // any other save, when somebody else changed the model in the meantime.
        return false === $id
            ? $this->create($model, $data, $employeeId, $creationKey)
            : $this->replace($model, (int) $id, $data, $employeeId);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function create(KitModel $model, array $data, ?int $employeeId, ?string $creationKey): KitModel
    {
        $now = date('Y-m-d H:i:s');
        $this->connection->insert(
            $this->table(TableNames::MODEL),
            $this->modelRow($data, $now) + ['creation_key' => $creationKey, 'date_add' => $now]
        );
        $id = (int) $this->connection->lastInsertId();
        // No DELETE here: on missing rows, it would lock the place where other models are inserted.
        $this->insertChildren($id, $data);
        $this->addRevision($id, 1, $data, $employeeId, $now);

        return $model->savedAs($id, 1, 0);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function replace(KitModel $model, int $id, array $data, ?int $employeeId): KitModel
    {
        $last = $this->connection->fetchAssociative(sprintf(
            'SELECT m.lock_version, r.revision, r.snapshot FROM %s m INNER JOIN %s r ON r.id_model = m.id'
            . ' WHERE m.id = ? ORDER BY r.revision DESC LIMIT 1',
            $this->table(TableNames::MODEL),
            $this->table(TableNames::MODEL_REVISION)
        ), [$id]);

        $revision = false === $last ? 0 : (int) $last['revision'];

        // A new revision would mark the kits "to resync" for nothing. The version that was read does not
        // matter here: the answer to a first try may have been lost.
        if (false !== $last && $last['snapshot'] === $this->encode($data)) {
            return $model->savedAs($id, $revision, (int) $last['lock_version']);
        }

        $now = date('Y-m-d H:i:s');
        // The write itself checks the version, and locks the model until the end of the transaction.
        $updated = $this->connection->update(
            $this->table(TableNames::MODEL),
            $this->modelRow($data, $now) + ['lock_version' => $model->lockVersion + 1],
            ['id' => $id, 'lock_version' => $model->lockVersion]
        );

        if (1 !== (int) $updated) {
            throw ModelChangedException::forModel($id);
        }

        // Nothing refers to the IDs of these rows: replacing them is simpler than comparing them.
        // The option values follow their option (ON DELETE CASCADE).
        foreach ([TableNames::MODEL_OPTION, TableNames::MODEL_PARAMETER, TableNames::MODEL_LINE] as $table) {
            $this->connection->delete($this->table($table), ['id_model' => $id]);
        }

        $this->insertChildren($id, $data);
        $this->addRevision($id, $revision + 1, $data, $employeeId, $now);
        $this->markKitsToResync($id, $now);

        return $model->savedAs($id, $revision + 1, $model->lockVersion + 1);
    }

    /**
     * Same rule as Kit::markToResync(), for all the kits of the model at once. Every kit gets a new lock
     * version, even when its status stays the same: it refuses the end of a publish, or a form, that is
     * based on the old rules (specification §7.6).
     */
    private function markKitsToResync(int $modelId, string $now): void
    {
        $this->connection->executeStatement(
            sprintf(
                'UPDATE %s SET status = CASE WHEN status = ? THEN ? ELSE status END, lock_version = lock_version + 1, date_upd = ? WHERE id_model = ?',
                $this->table(TableNames::KIT)
            ),
            [KitStatus::Synced->value, KitStatus::ToResync->value, $now, $modelId]
        );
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
     * @param array<string, mixed> $data
     */
    private function insertChildren(int $id, array $data): void
    {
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
    private function addRevision(int $id, int $revision, array $data, ?int $employeeId, string $now): void
    {
        $this->connection->insert($this->table(TableNames::MODEL_REVISION), [
            'id_model' => $id,
            'revision' => $revision,
            'snapshot' => $this->encode($data),
            'id_employee' => $employeeId,
            'date_add' => $now,
        ]);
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
