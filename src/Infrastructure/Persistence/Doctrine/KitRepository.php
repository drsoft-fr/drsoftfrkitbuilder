<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use DrSoftFr\Module\KitBuilder\Domain\Entity\Kit;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\DamagedKitException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\ProductAlreadyKitException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit\KitStatus;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\TableNames;
use Throwable;

final class KitRepository implements KitRepositoryInterface
{
    private readonly string $table;

    public function __construct(private readonly Connection $connection, string $databasePrefix)
    {
        $this->table = $databasePrefix . TableNames::KIT;
    }

    public function find(int $productId): ?Kit
    {
        $row = $this->connection->fetchAssociative("SELECT * FROM {$this->table} WHERE id_product = ?", [$productId]);

        if (false === $row) {
            return null;
        }

        try {
            return Kit::restore(
                (int) $row['id_product'],
                (int) $row['id_model'],
                array_map(
                    static fn (string $value): Rational => Rational::fromString($value),
                    json_decode((string) $row['parameters'], true, 2, JSON_THROW_ON_ERROR)
                ),
                KitStatus::from((string) $row['status']),
                null === $row['last_sync_revision'] ? null : (int) $row['last_sync_revision'],
                null === $row['last_sync_date'] ? null : new DateTimeImmutable((string) $row['last_sync_date']),
                (int) $row['lock_version']
            );
        } catch (Throwable $e) {
            // JSON, number, type, status or date: whatever is wrong, this kit cannot be read.
            throw DamagedKitException::forProduct($productId, $e);
        }
    }

    public function add(Kit $kit): void
    {
        $now = date('Y-m-d H:i:s');

        try {
            $this->connection->insert($this->table, $this->row($kit, $now) + [
                'id_product' => $kit->productId,
                'id_model' => $kit->modelId,
                'lock_version' => $kit->lockVersion,
                'date_add' => $now,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            throw ProductAlreadyKitException::forProduct($kit->productId, $e);
        } catch (ForeignKeyConstraintViolationException) {
            throw ModelNotFoundException::forModel($kit->modelId);
        } catch (RetryableException $e) {
            throw KitBusyException::because($e);
        }
    }

    public function save(Kit $kit): void
    {
        try {
            $updated = $this->connection->update(
                $this->table,
                $this->row($kit, date('Y-m-d H:i:s')) + ['lock_version' => $kit->lockVersion + 1],
                ['id_product' => $kit->productId, 'id_model' => $kit->modelId, 'lock_version' => $kit->lockVersion]
            );
        } catch (RetryableException $e) {
            throw KitBusyException::because($e);
        }

        if (1 !== (int) $updated) {
            throw KitChangedException::forProduct($kit->productId);
        }
    }

    public function remove(int $productId): void
    {
        try {
            // The compositions and the component index follow the kit (ON DELETE CASCADE).
            $deleted = $this->connection->delete($this->table, ['id_product' => $productId]);
        } catch (RetryableException $e) {
            throw KitBusyException::because($e);
        }

        if (0 === (int) $deleted) {
            throw KitNotFoundException::forProduct($productId);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Kit $kit, string $now): array
    {
        return [
            'parameters' => json_encode(
                array_map(static fn (Rational $value): string => $value->toString(), $kit->parameters()),
                JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT
            ),
            'status' => $kit->status()->value,
            'last_sync_revision' => $kit->lastSyncRevision(),
            'last_sync_date' => $kit->lastSyncDate()?->format('Y-m-d H:i:s'),
            'date_upd' => $now,
        ];
    }
}
