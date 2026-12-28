<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;

/**
 * Read-only checks of the module installation (diagnostics page).
 *
 * DBAL calls limited to those valid in DBAL 2.13 (PrestaShop 8.x) and 3.9 (9.x): phase 0 note §6.
 */
final class InstallationInspector
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $databasePrefix
    ) {
    }

    /**
     * @return string[] Module tables (without the shop prefix) that do not exist
     */
    public function missingTables(): array
    {
        $expected = [];

        foreach (TableNames::ALL as $table) {
            $expected[$this->databasePrefix . $table] = $table;
        }

        // Exact names: SHOW TABLES LIKE would treat "_" as a wildcard.
        $rows = $this->connection->fetchAllAssociative(
            'SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('
            . implode(', ', array_fill(0, count($expected), '?')) . ')',
            array_keys($expected)
        );

        foreach ($rows as $row) {
            unset($expected[(string) $row['name']]);
        }

        return array_values($expected);
    }

    /**
     * Without InnoDB, MySQL ignores the foreign keys and the transactions without any error.
     *
     * @return string[] Module tables (with the shop prefix) that use another engine
     */
    public function tablesWithoutInnoDb(): array
    {
        $tables = array_map(fn (string $table): string => $this->databasePrefix . $table, TableNames::ALL);

        return array_map('strval', $this->connection->fetchFirstColumn(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE <> 'InnoDB' AND TABLE_NAME IN ("
            . implode(', ', array_fill(0, count($tables), '?')) . ')',
            $tables
        ));
    }

    /**
     * @return string|null Version recorded by PrestaShop for the module, null when not installed
     */
    public function installedVersion(string $moduleName): ?string
    {
        $version = $this->connection->fetchOne(
            'SELECT version FROM ' . $this->databasePrefix . 'module WHERE name = ?',
            [$moduleName]
        );

        return false === $version || null === $version ? null : (string) $version;
    }
}
