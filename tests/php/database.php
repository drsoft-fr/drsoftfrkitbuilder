<?php

declare(strict_types=1);

/*
 * Repositories against a real database: SQLite in memory, built from install.sql.
 *
 * Doctrine DBAL comes from a PrestaShop shop (2.13 in 8.x, 3.x in 9.x):
 *
 *     make test-database SHOP=/path/to/shop
 */

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\RetryableException;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelNormalizer;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\DamagedModelException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine\KitModelRepository;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\TableNames;

$shop = $argv[1] ?? '';

if (PHP_SAPI !== 'cli' || !is_file($shop . '/vendor/autoload.php') || !extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "Usage: php tests/php/database.php /path/to/shop (needs pdo_sqlite)\n");
    exit(1);
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require $shop . '/vendor/autoload.php';

$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    ++$checks;

    if (!$condition) {
        throw new RuntimeException($message);
    }
};

/**
 * Counts the deletions, and can fail like MySQL does on a deadlock.
 */
final class TestConnection extends Connection
{
    public int $deletes = 0;
    public bool $deadlock = false;

    public function delete($table, array $criteria, array $types = [])
    {
        ++$this->deletes;

        return parent::delete($table, $criteria, $types);
    }

    public function insert($table, array $data, array $types = [])
    {
        if ($this->deadlock && str_ends_with($table, TableNames::MODEL_REVISION)) {
            throw new class('Deadlock found') extends RuntimeException implements RetryableException {
            };
        }

        return parent::insert($table, $data, $types);
    }
}

$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => TestConnection::class]);
$connection->executeStatement('PRAGMA foreign_keys = ON');

// Same columns, unique keys and foreign keys as MySQL, in the words of SQLite.
$sql = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Infrastructure/Install/Resources/sql/install.sql');
$sql = (string) preg_replace([
    '/_DB_PREFIX_/',
    '/`id`\s+INT\(10\) UNSIGNED\s+NOT NULL AUTO_INCREMENT/',
    '/^\s*PRIMARY KEY \(`id`\),?\n/m',
    '/UNIQUE KEY `\w+`/',
    '/^\s*KEY `\w+` \([^)]*\),?\n/m',
    '/ UNSIGNED| CHARACTER SET ascii/',
    // MySQL gives decimals as text; SQLite would give floats.
    '/DECIMAL\(20, 6\)/',
    '/\) ENGINE.*?;/s',
    '/,\s*\);/',
], ['ps_', '`id` INTEGER PRIMARY KEY AUTOINCREMENT', '', 'UNIQUE', '', '', 'TEXT', ');', ');'], $sql);

foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    $connection->executeStatement($statement);
}

$count = static fn (string $table): int => (int) $connection->fetchOne('SELECT COUNT(*) FROM ps_' . $table);
$normalizer = new KitModelNormalizer();
$repository = new KitModelRepository($connection, 'ps_', $normalizer);
$data = require __DIR__ . '/fixtures/model.php';

// Create, read again.
$created = $repository->save($normalizer->denormalize($data), 5);
$check([$created->id, $created->revision, $created->lockVersion] === [1, 1, 0], 'Identity of a new model.');
$check($connection->deletes === 0, 'Creating a model must not lock the rows of others with useless deletions.');
$read = $repository->find(1);
$check(null !== $read && $normalizer->normalize($read) === $data, 'A model must be read as it was saved.');
$check([$read->id, $read->revision, $read->lockVersion] === [1, 1, 0], 'Identity of the model that was read.');
$check($repository->find(99) === null, 'An unknown model gives null.');
$check((int) $connection->fetchOne('SELECT id_employee FROM ps_' . TableNames::MODEL_REVISION) === 5, 'The revision has an author.');

// Saved without any change: same revision, nothing written.
$same = $repository->save($read, 6);
$check([$same->id, $same->revision, $same->lockVersion] === [1, 1, 0], 'A save without change keeps the revision.');
$check($count(TableNames::MODEL_REVISION) === 1 && $connection->deletes === 0, 'A save without change writes nothing.');

// Two tabs opened on the same model: the second save is refused and changes nothing.
$changed = ['name' => 'Second', 'lines' => [$data['lines'][0]], 'options' => array_reverse($data['options'])] + $data;
$saved = $repository->save($normalizer->denormalize($changed, 1, 1, 0), null);
$check([$saved->revision, $saved->lockVersion] === [2, 1], 'A save adds a revision and a lock version.');
$expected = $normalizer->normalize($normalizer->denormalize($changed));
$check($normalizer->normalize($repository->find(1)) === $expected, 'The new version replaces the old one, orders included.');
$refused = false;

try {
    $repository->save($normalizer->denormalize(['name' => 'Late'] + $data, 1, 1, 0), null);
} catch (ModelChangedException) {
    $refused = true;
}

$check($refused, 'A save based on an old version must be refused.');
$refused = false;

try {
    $repository->save($normalizer->denormalize($changed, 1, 1, 0), null);
} catch (ModelChangedException) {
    $refused = true;
}

$check($refused, 'An old version is refused even with the current content.');
$check($normalizer->normalize($repository->find(1)) === $expected && $count(TableNames::MODEL_REVISION) === 2, 'A refused save changes nothing.');
$check($count(TableNames::MODEL_OPTION) === 2 && $count(TableNames::MODEL_OPTION_VALUE) === 4 && $count(TableNames::MODEL_LINE) === 1, 'No row of the old version is left.');

// A failure in the middle of the save: nothing is kept.
$failed = false;

try {
    $repository->save($normalizer->denormalize(['lines' => [$data['lines'][0], $data['lines'][0]]] + $data, 1, 2, 1), null);
} catch (Throwable) {
    $failed = true;
}

$check($failed && $normalizer->normalize($repository->find(1)) === $expected, 'A failed save is undone entirely.');
$check($repository->find(1)?->lockVersion === 1, 'A failed save keeps the lock version.');

// A deadlock: undone, and reported as something to try again.
$connection->deadlock = true;
$busy = null;

try {
    $repository->save($normalizer->denormalize($data, 1, 2, 1), null);
} catch (ModelBusyException $e) {
    $busy = $e;
}

$connection->deadlock = false;
$check($busy?->getPrevious() instanceof RetryableException, 'A deadlock must be reported as a busy model.');
$check($normalizer->normalize($repository->find(1)) === $expected && $repository->find(1)?->lockVersion === 1, 'A deadlock changes nothing.');

// Revisions keep the whole model; another model does not disturb them.
$snapshot = $connection->fetchOne('SELECT snapshot FROM ps_' . TableNames::MODEL_REVISION . ' WHERE id_model = 1 AND revision = 1');
$check($normalizer->normalize($normalizer->denormalize(json_decode((string) $snapshot, true))) === $data, 'A revision can be read again.');
$other = $repository->save($normalizer->denormalize($data), null);
$check([$other->id, $other->revision] === [2, 1] && $repository->find(1)?->revision === 2, 'Each model has its own revisions.');

$connection->delete('ps_' . TableNames::MODEL, ['id' => 1]);
$refused = false;

try {
    $repository->save($normalizer->denormalize($data, 1, 2, 1), null);
} catch (ModelChangedException) {
    $refused = true;
}

$check($refused && $repository->find(1) === null, 'A deleted model must not come back.');

// Stored data changed outside the module: the error names the model.
foreach (['{"type":"old"}', '{'] as $damage) {
    $connection->update('ps_' . TableNames::MODEL_LINE, ['resolver' => $damage], ['id_model' => 2]);
    $message = '';

    try {
        $repository->find(2);
    } catch (DamagedModelException $e) {
        $message = $e->getMessage();
    }

    $check(str_contains($message, 'model 2 is damaged'), 'Damaged data must name its model.');
}

$dbal = (new ReflectionClass(Connection::class))->hasMethod('fetchAssoc') ? '2' : '3';
echo "OK: $checks database checks (DBAL $dbal)\n";
