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
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelNormalizer;
use DrSoftFr\Module\KitBuilder\Domain\Entity\Kit;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\DamagedKitException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\ProductAlreadyKitException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\DamagedModelException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelInUseException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit\KitStatus;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;
use DrSoftFr\Module\KitBuilder\Infrastructure\Grid\QueryBuilder\KitModelQueryBuilder;
use DrSoftFr\Module\KitBuilder\Infrastructure\Grid\QueryBuilder\KitQueryBuilder;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine\AttributeRepository;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine\CatalogRepository;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine\KitModelRepository;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine\KitRepository;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine\ProductRepository;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\TableNames;
use DrSoftFr\Module\KitBuilder\Domain\Service\ModelValidator;
use DrSoftFr\Module\KitBuilder\UI\Admin\Presenter\ModelEditorPresenter;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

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
 * Main class of the module, which needs a running shop: only its constant is used here.
 */
final class drsoftfrkitbuilder
{
    public const TRANSLATION_DOMAIN = 'test';
}

/**
 * Counts the deletions, and can fail like MySQL does on a deadlock.
 */
final class TestConnection extends Connection
{
    public int $deletes = 0;
    public bool $deadlock = false;
    public bool $deleteDeadlock = false;
    /** Number of searches of a creation key that find nothing, as if the other request were not over. */
    public int $hiddenKeys = 0;

    public function fetchOne(string $query, array $params = [], array $types = [])
    {
        if ($this->hiddenKeys > 0 && str_contains($query, 'creation_key = ?')) {
            --$this->hiddenKeys;

            return false;
        }

        return parent::fetchOne($query, $params, $types);
    }

    public function delete($table, array $criteria, array $types = [])
    {
        ++$this->deletes;

        if ($this->deleteDeadlock) {
            throw new class('Deadlock found') extends RuntimeException implements RetryableException {
            };
        }

        return $this->foreignKeys(fn () => parent::delete($table, $criteria, $types));
    }

    /**
     * The SQLite driver of DBAL 2 does not recognize this error; its MySQL driver does (1451, 1452).
     */
    private function foreignKeys(callable $write)
    {
        try {
            return $write();
        } catch (DriverException $e) {
            if (!$e instanceof ForeignKeyConstraintViolationException && str_contains($e->getMessage(), 'FOREIGN KEY constraint failed')) {
                throw new ForeignKeyConstraintViolationException($e->getMessage(), $e->getPrevious());
            }

            throw $e;
        }
    }

    public function insert($table, array $data, array $types = [])
    {
        if ($this->deadlock && str_ends_with($table, TableNames::MODEL_REVISION)) {
            throw new class('Deadlock found') extends RuntimeException implements RetryableException {
            };
        }

        return $this->foreignKeys(fn () => parent::insert($table, $data, $types));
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
$again = $repository->save($normalizer->denormalize($changed, 1, 1, 0), null);
$check([$again->revision, $again->lockVersion] === [2, 1], 'The same save sent again after a lost answer succeeds, and writes nothing.');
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

// The same creation sent again makes one model; another key, or no key, makes another one.
$key = str_repeat('a1', 16);
$new = $normalizer->denormalize(['name' => 'New'] + $data);
$first = $repository->save($new, 5, $key);
$again = $repository->save($new, 5, $key);
$check([$again->id, $again->revision, $again->lockVersion] === [$first->id, 1, 0], 'A creation sent twice makes one model.');
$corrected = $repository->save($normalizer->denormalize(['name' => 'Corrected'] + $data), 5, $key);
$check([$corrected->id, $corrected->revision, $corrected->lockVersion] === [$first->id, 2, 1], 'A creation sent again with a change updates its model.');
$refused = false;

try {
    $repository->save($new, 5, $key);
} catch (ModelChangedException) {
    $refused = true;
}

$check($refused && $repository->find($first->id)?->name === 'Corrected', 'A creation sent again never replaces a later change.');
$models = $count(TableNames::MODEL);
$second = $repository->save($new, 5, str_repeat('b2', 16));
$check($second->id !== $first->id && $count(TableNames::MODEL) === $models + 1, 'Another key makes another model.');

// Both requests looked for the key before either of them wrote it.
$connection->hiddenKeys = 1;
$same = $repository->save($new, 5, str_repeat('b2', 16));
$check($same->id === $second->id && $connection->hiddenKeys === 0 && $count(TableNames::MODEL) === $models + 1, 'Two creations at the same moment make one model.');
$failed = false;

try {
    $repository->save($normalizer->denormalize(['lines' => [$data['lines'][0], $data['lines'][0]]] + $data), 5, str_repeat('c3', 16));
} catch (UniqueConstraintViolationException) {
    $failed = true;
}

$check($failed && $count(TableNames::MODEL) === $models + 1, 'Another duplicate is still an error, and nothing is kept.');
$connection->delete('ps_' . TableNames::MODEL, ['id' => $first->id]);
$connection->delete('ps_' . TableNames::MODEL, ['id' => $second->id]);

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

// Models grid.
$grid = new KitModelQueryBuilder($connection, 'ps_');
$criteria = static function (array $filters, ?string $orderBy, ?string $orderWay, ?int $limit, ?int $offset): SearchCriteriaInterface {
    return new class($filters, $orderBy, $orderWay, $limit, $offset) implements SearchCriteriaInterface {
        public function __construct(private array $filters, private ?string $orderBy, private ?string $orderWay, private ?int $limit, private ?int $offset)
        {
        }

        public function getOrderBy()
        {
            return $this->orderBy;
        }

        public function getOrderWay()
        {
            return $this->orderWay;
        }

        public function getOffset()
        {
            return $this->offset;
        }

        public function getLimit()
        {
            return $this->limit;
        }

        public function getFilters()
        {
            return $this->filters;
        }
    };
};
$search = static function (array $filters = [], ?string $orderBy = 'id', ?string $orderWay = 'asc', ?int $limit = null, ?int $offset = null) use ($grid, $criteria): array {
    $criteria = $criteria($filters, $orderBy, $orderWay, $limit, $offset);
    $select = $grid->getSearchQueryBuilder($criteria);
    $total = $grid->getCountQueryBuilder($criteria);
    $connection = $select->getConnection();

    return [
        array_map(
            static fn (array $row): array => [(int) $row['id'], (int) $row['kits'], (int) $row['revision'], (int) $row['active']],
            $connection->fetchAllAssociative($select->getSQL(), $select->getParameters())
        ),
        (int) $connection->fetchOne($total->getSQL(), $total->getParameters()),
    ];
};

$connection->executeStatement('DELETE FROM ps_' . TableNames::MODEL);
$first = $repository->save($normalizer->denormalize(['name' => 'Alpha 100%'] + $data), null)->id;
$second = $repository->save($normalizer->denormalize(['name' => 'Beta', 'active' => false] + $data), null)->id;
$third = $repository->save($normalizer->denormalize(['name' => 'Alpha 2'] + $data), null)->id;
$repository->save($normalizer->denormalize(['name' => 'Alpha 3'] + $data, $third, 1, 0), null);

foreach ([101, 102] as $product) {
    $connection->insert('ps_' . TableNames::KIT, ['id_product' => $product, 'id_model' => $second, 'parameters' => '{}', 'date_add' => '2026-01-01', 'date_upd' => '2026-01-01']);
}

$rows = [$first => [$first, 0, 1, 1], $second => [$second, 2, 1, 0], $third => [$third, 0, 2, 1]];
$check($search() === [array_values($rows), 3], 'The grid counts the kits and gives the last revision.');
$check($search(['name' => '100%']) === [[$rows[$first]], 1], 'Filter by name, % being an ordinary character.');
$check($search(['name' => '%']) === [[$rows[$first]], 1], 'A lone % is not a wildcard.');
$check($search(['active' => '0']) === [[$rows[$second]], 1], 'Filter the inactive models.');
$check($search(['id' => $third, 'name' => '', 'active' => null, 'unknown' => 'x']) === [[$rows[$third]], 1], 'Empty and unknown filters are ignored.');
$check($search([], 'kits', 'desc') === [[$rows[$second], $rows[$first], $rows[$third]], 3], 'Sort by a computed column, then by ID.');
$check($search([], 'id', 'desc', 1, 1) === [[$rows[$second]], 3], 'Pages.');
$check($search([], 'name; DROP TABLE x', 'asc, 1') === [array_values($rows), 3], 'An unknown sort column or order is ignored.');

// Delete: refused while kits use the model, otherwise nothing is left.
$refused = false;

try {
    $repository->delete($second);
} catch (ModelInUseException) {
    $refused = true;
}

$check($refused && $repository->find($second)?->name === 'Beta', 'A model used by kits must not be deleted.');
$connection->deleteDeadlock = true;
$busy = null;

try {
    $repository->delete($third);
} catch (ModelBusyException $e) {
    $busy = $e;
}

$connection->deleteDeadlock = false;
$check($busy?->getPrevious() instanceof RetryableException && $repository->find($third) !== null, 'A deadlock keeps the model, and is reported as something to try again.');
$connection->update('ps_' . TableNames::MODEL_LINE, ['resolver' => '{'], ['id_model' => $third]);
$gone = $repository->delete($third);
$check([$gone->id, $gone->name, $gone->revision] === [$third, 'Alpha 3', 2], 'A deleted model gives its name and last revision for the log, even when its data is damaged.');
$repository->delete($first);
$check($repository->find($third) === null, 'The model is deleted.');
$left = array_map($count, [TableNames::MODEL, TableNames::MODEL_REVISION, TableNames::MODEL_OPTION, TableNames::MODEL_PARAMETER, TableNames::MODEL_LINE, TableNames::KIT]);
$check($left === [1, 1, count($data['options']), count($data['parameters']), count($data['lines']), 2], 'Only the rows of the other model are left.');
$missing = false;

try {
    $repository->delete($third);
} catch (ModelNotFoundException) {
    $missing = true;
}

$check($missing, 'Deleting twice says that the model no longer exists.');

// Attributes of the shop: PrestaShop tables, reduced to the columns the module reads.
foreach ([
    'CREATE TABLE ps_attribute_group (id_attribute_group INTEGER, position INTEGER)',
    'CREATE TABLE ps_attribute_group_lang (id_attribute_group INTEGER, id_lang INTEGER, name TEXT, public_name TEXT)',
    'CREATE TABLE ps_attribute (id_attribute INTEGER, id_attribute_group INTEGER, position INTEGER)',
    'CREATE TABLE ps_attribute_lang (id_attribute INTEGER, id_lang INTEGER, name TEXT)',
    'INSERT INTO ps_attribute_group VALUES (1, 1), (2, 0), (3, 2)',
    "INSERT INTO ps_attribute_group_lang VALUES (1, 1, 'pa_color', 'Color'), (1, 2, 'pa_couleur', 'Couleur'), (2, 2, 'pa_hauteur', 'Hauteur'), (3, 2, 'Vide', '')",
    'INSERT INTO ps_attribute VALUES (11, 1, 1), (12, 1, 0), (21, 2, 0)',
    "INSERT INTO ps_attribute_lang VALUES (11, 2, 'Gris'), (12, 1, 'Green'), (12, 2, 'Vert'), (21, 2, '1.53')",
] as $statement) {
    $connection->executeStatement($statement);
}

$attributes = new AttributeRepository($connection, 'ps_');
$check($attributes->attributeIds([]) === [], 'No group asked, no query.');
$found = $attributes->attributeIds([1, 3, 9]);
ksort($found);
$check(array_keys($found) === [1, 3] && $found[3] === [], 'An empty group exists, an unknown one does not.');
$check([] === array_diff([11, 12], $found[1]) && count($found[1]) === 2, 'Attributes of a group.');
$check($attributes->groups(2) === [
    ['id' => 2, 'name' => 'Hauteur', 'attributes' => [['id' => 21, 'name' => '1.53']]],
    ['id' => 1, 'name' => 'Couleur', 'attributes' => [['id' => 12, 'name' => 'Vert'], ['id' => 11, 'name' => 'Gris']]],
    ['id' => 3, 'name' => 'Vide', 'attributes' => []],
], 'Groups and attributes in the order of the shop, in the language asked.');
$check($attributes->groups(1)[0]['name'] === '#2', 'A name missing in a language is replaced by the ID.');
$connection->executeStatement("UPDATE ps_attribute_group_lang SET public_name = 'couleur' WHERE id_attribute_group = 3");
$check(array_column($attributes->groups(2), 'name') === ['Hauteur', 'Couleur (pa_couleur)', 'couleur (Vide)'], 'Groups with the same public name are told apart by the internal one.');
$connection->executeStatement("UPDATE ps_attribute_group_lang SET public_name = '' WHERE id_attribute_group = 3");

// Products of the shop: 1 with two combinations, 2 disabled in its shop only, 3 not finished, 4 without a name.
foreach ([
    'CREATE TABLE ps_product (id_product INTEGER, reference TEXT, active INTEGER, state INTEGER, id_shop_default INTEGER)',
    'CREATE TABLE ps_product_shop (id_product INTEGER, id_shop INTEGER, active INTEGER)',
    'CREATE TABLE ps_product_lang (id_product INTEGER, id_shop INTEGER, id_lang INTEGER, name TEXT)',
    'CREATE TABLE ps_product_attribute (id_product_attribute INTEGER, id_product INTEGER)',
    'CREATE TABLE ps_product_attribute_combination (id_product_attribute INTEGER, id_attribute INTEGER)',
    "INSERT INTO ps_product VALUES (1, 'POST-100%', 1, 1, 1), (2, 'CAP', 1, 1, 1), (3, 'DRAFT', 1, 0, 1), (4, '', 1, 1, 1)",
    'INSERT INTO ps_product_shop VALUES (1, 1, 1), (2, 1, 0), (3, 1, 1)',
    "INSERT INTO ps_product_lang VALUES (1, 1, 1, 'Post'), (1, 1, 2, 'Poteau'), (1, 2, 2, 'Other shop'), (2, 1, 2, 'Capuchon poteau'), (3, 1, 2, 'Poteau brouillon')",
    'INSERT INTO ps_product_attribute VALUES (7, 1), (8, 1)',
    'INSERT INTO ps_product_attribute_combination VALUES (7, 11), (7, 21)',
] as $statement) {
    $connection->executeStatement($statement);
}

$products = new ProductRepository($connection, 'ps_');
$states = $products->states([1, 2, 3, 4, 9]);
ksort($states);
$check($products->states([]) === [] && $products->details([], 2) === [], 'No product asked, no query.');
$check($states === [
    1 => ['active' => true, 'combinationIds' => [7, 8]],
    2 => ['active' => false, 'combinationIds' => []],
    4 => ['active' => true, 'combinationIds' => []],
], 'Products that exist, with the state of their shop.');
$ids = static fn (string $text): array => array_column($products->search($text, 2), 'id');
$check($ids('oteau') === [2, 1], 'Search by name, in the order of the names.');
$check($ids('100%') === [1] && $ids('%') === [1], 'Search by reference, % being an ordinary character.');
$check($ids('4') === [4] && $ids('3') === [], 'Search by ID, without the products that are not finished.');

foreach (range(100, 125) as $id) {
    $connection->executeStatement("INSERT INTO ps_product VALUES ($id, '" . (125 === $id ? '4' : "R-$id-4") . "', 1, 1, 1)");
    $connection->executeStatement("INSERT INTO ps_product_lang VALUES ($id, 1, 2, 'Accessoire $id')");
}

$check(array_slice($ids('4'), 0, 3) === [4, 125, 100] && count($ids('4')) === ProductRepository::SEARCH_LIMIT, 'The exact ID, then the exact reference, come before the other results.');
$check($products->details([1, 4], 2) === [
    ['id' => 1, 'name' => 'Poteau', 'reference' => 'POST-100%', 'active' => true, 'combinations' => [
        ['id' => 7, 'name' => 'Hauteur: 1.53, Couleur: Gris', 'attributeIds' => [2 => 21, 1 => 11]],
        ['id' => 8, 'name' => '#8', 'attributeIds' => []],
    ]],
    ['id' => 4, 'name' => '#4', 'reference' => '', 'active' => true, 'combinations' => []],
], 'Products with the names and the attributes of their combinations.');

// Description of the catalog for the export and the import, default language first.
foreach ([
    'CREATE TABLE ps_lang (id_lang INTEGER, iso_code TEXT)',
    "INSERT INTO ps_lang VALUES (1, 'en'), (2, 'fr')",
    'CREATE TABLE ps_configuration (name TEXT, value TEXT, id_shop INTEGER, id_shop_group INTEGER)',
    "INSERT INTO ps_configuration VALUES ('PS_LANG_DEFAULT', '2', NULL, NULL), ('PS_LANG_DEFAULT', '1', 1, 1)",
] as $statement) {
    $connection->executeStatement($statement);
}

$catalog = new CatalogRepository($connection, 'ps_');
$check($catalog->attributeGroups() === [
    ['id' => 2, 'names' => ['fr' => 'pa_hauteur'], 'attributes' => [['id' => 21, 'names' => ['fr' => '1.53']]]],
    ['id' => 1, 'names' => ['fr' => 'pa_couleur', 'en' => 'pa_color'], 'attributes' => [
        ['id' => 12, 'names' => ['fr' => 'Vert', 'en' => 'Green']],
        ['id' => 11, 'names' => ['fr' => 'Gris']],
    ]],
    ['id' => 3, 'names' => ['fr' => 'Vide'], 'attributes' => []],
], 'Attribute groups with their internal names in every language.');
$post = ['id' => 1, 'reference' => 'POST-100%', 'names' => ['fr' => 'Poteau', 'en' => 'Post'], 'combinations' => [
    ['id' => 7, 'attributeIds' => [11, 21]], ['id' => 8, 'attributeIds' => []],
]];
$check($catalog->products([]) === [] && $catalog->products([1, 3, 9]) === [$post], 'Products that exist, with the names of their own shop and their combinations.');
$check($catalog->findProducts([], []) === [] && $catalog->findProducts(['POST-100%'], []) === [$post], 'Products by reference.');
$check($catalog->findProducts([], ['Post', 'Poteau brouillon']) === [$post], 'Products by name in any language, without those that are not finished.');
$check(array_column($catalog->findProducts(['CAP'], ['Poteau']), 'id') === [1, 2], 'Products by reference or by name.');

// Model editor: problems are placed in a tab, with the names of the shop.
$translator = new class() implements TranslatorInterface {
    public function trans($id, array $parameters = [], $domain = null, $locale = null): string
    {
        return strtr((string) $id, $parameters);
    }

    public function getLocale(): string
    {
        return 'en';
    }
};
$presenter = new ModelEditorPresenter($normalizer, $attributes, $products, $translator);
$wrong = $data;
$wrong['name'] = '';
$wrong['options'][1]['values'][1]['code'] = 'é';
$wrong['parameters'][1]['code'] = 'max';
$wrong['lines'][0]['quantityFormula'] = 'ceil(WIDTH) + ?';
$wrong['exclusions'][] = ['groups' => [[['attributeGroupId' => 1, 'operator' => 'equals', 'attributeIds' => [99]]]]];
$wrong['settings']['referencePattern'] = '{option:9}';
$wrongModel = $normalizer->denormalize($wrong);
$found = (new ModelValidator())->validate($wrongModel);
$issueOfLine = array_values(array_filter($found, static fn ($issue): bool => isset($issue->context['line'])))[0];
$problems = $presenter->issues($found, $wrongModel, 2);
$shown = array_map(
    static fn (array $issue): string => $issue['tab'] . ' / ' . $issue['place'] . ' / ' . $issue['message'],
    $problems
);
$check($shown === [
    'general /  / The model has no name.',
    'options / Couleur, Vert / The code "é" is not valid: use 1 to 32 letters without accent, digits or the characters _ . -',
    'parameters / Parameter max / "max" is the name of a function: choose another code.',
    'lines / Line Panels / The formula is not valid at character 15.',
    'exclusions / Exclusion 2 / The value "#99" is used here, but the option "Couleur" does not have it.',
    'settings / Reference pattern / The reference pattern contains {option:9}, which the model does not have.',
], 'Problems shown: ' . implode("\n", $shown));
$check(array_column($problems, 'line') === [null, null, null, 'panels', null, null] && $problems[3]['severity'] === 'error', 'The problems of a line carry its code.');
$check(array_column($problems, 'exclusion') === [null, null, null, null, 2, null], 'The problems of an exclusion carry its number, from 1.');
$withoutGroups = new ModelEditorPresenter($normalizer, new AttributeRepository($connection, 'missing_'), $products, $translator);
$check(count($withoutGroups->issues([$issueOfLine], $wrongModel, 2)) === 1, 'The attributes of the shop are not read for a problem that names none.');
$page = $presenter->page($normalizer->denormalize($data, 4, 3, 2), 2);
$check([$page['id'], $page['revision'], $page['lockVersion'], $page['groups'][0]['name'], count($page['texts'])] === [4, 3, 2, 'Hauteur', count(ModelEditorPresenter::TEXTS)], 'Data of the editor page.');

$page = $presenter->page(KitModel::blank(), 2);
$check([$page['id'], $page['model']['name'], $page['model']['lines'], $page['products']] === [null, '', [], []], 'Data of the page that creates a model.');
$check($normalizer->normalize($normalizer->denormalize($page['model'])) === $page['model'], 'A new model can be sent back as it is.');

$dbal = (new ReflectionClass(Connection::class))->hasMethod('fetchAssoc') ? '2' : '3';
// Products that can be kits: PrestaShop gives no combinations to a pack or a virtual product.
foreach (["product_type TEXT DEFAULT 'standard'", 'cache_is_pack INTEGER DEFAULT 0', 'is_virtual INTEGER DEFAULT 0'] as $column) {
    $connection->executeStatement("ALTER TABLE ps_product ADD COLUMN $column");
}

$accepted = [];

foreach ([
    [['product_type' => 'combinations'], true],
    [['product_type' => 'standard', 'active' => 0], true],
    [['product_type' => ''], true],
    [['product_type' => 'pack'], false],
    [['product_type' => 'virtual'], false],
    [['product_type' => '', 'cache_is_pack' => 1], false],
    [['product_type' => '', 'is_virtual' => 1], false],
    [['product_type' => 'standard', 'state' => 0], null],
] as $index => [$row, $expected]) {
    $connection->insert('ps_product', $row + ['id_product' => 9000 + $index, 'state' => 1]);
    $check($products->acceptsCombinations(9000 + $index) === $expected, 'Product that can be a kit: ' . json_encode($row));
}

$check($products->acceptsCombinations(8999) === null, 'An unknown product gives null.');

// Kits. Last, because they use the PrestaShop tables created above.
$connection->executeStatement('DELETE FROM ps_' . TableNames::KIT);
$connection->executeStatement('DELETE FROM ps_' . TableNames::MODEL);
$kits = new KitRepository($connection, 'ps_');
$model = $repository->save($normalizer->denormalize(['name' => 'Kits'] + $data), null);
$otherModel = $repository->save($normalizer->denormalize(['name' => 'Others', 'active' => false] + $data), null);
$thrown = static function (callable $action): ?Throwable {
    try {
        $action();
    } catch (Throwable $t) {
        return $t;
    }

    return null;
};

$check($kits->find(501) === null, 'An unknown kit gives null.');
$kits->add(Kit::adopt(501, $model->id, ['LENGTH' => Rational::fromString('12.5')]));
$kits->add(Kit::adopt(502, $model->id, []));
$kits->add(Kit::adopt(503, $otherModel->id, []));
$read = $kits->find(501);
$check([$read->productId, $read->modelId, $read->status(), $read->lockVersion, $read->parameters()['LENGTH']->toString()] === [501, $model->id, KitStatus::New, 0, '12.5'], 'A kit must be read as it was saved.');
$check($kits->find(502)?->parameters() === [], 'A kit without parameters.');
$check($thrown(static fn () => $kits->add(Kit::adopt(501, $otherModel->id, []))) instanceof ProductAlreadyKitException, 'A product has one kit.');
$check($kits->find(501)?->modelId === $model->id, 'The first kit stays.');
$check($thrown(static fn () => $kits->add(Kit::adopt(504, 9999, []))) instanceof ModelNotFoundException, 'The model was deleted in the meantime.');

$old = $kits->find(501);
$read->changeParameters(['LENGTH' => Rational::fromInt(50)]);
$kits->save($read);
$check($kits->find(501)?->lockVersion === 1 && $kits->find(501)->parameters()['LENGTH']->toInt() === 50, 'A save adds a lock version.');
$old->changeParameters([]);
$check($thrown(static fn () => $kits->save($old)) instanceof KitChangedException, 'A save based on an old version must be refused.');
$check($kits->find(501)?->parameters()['LENGTH']->toInt() === 50, 'A refused save changes nothing.');

// Saving the model: published kits need a resync, and every kit of this model gets a new version.
$published = new DateTimeImmutable('2030-01-02 03:04:05');

foreach ([501, 503] as $product) {
    $kit = $kits->find($product);
    $kit->markSynced(1, 1, $published);
    $kits->save($kit);
}

$failing = $kits->find(502);
$failing->markError();
$kits->save($failing);
$kits->add(Kit::adopt(505, $model->id, []));
$read = $kits->find(501);
$check($read->status() === KitStatus::Synced && $read->lastSyncDate() == $published && $read->lastSyncRevision() === 1, 'The last sync is stored.');
$versions = static fn (): array => array_map(static fn (int $product): array => [$kits->find($product)->status(), $kits->find($product)->lockVersion], [501, 502, 503, 505]);
$before = $versions();
$repository->save($model, null);
$check($versions() === $before, 'A model saved without change leaves its kits alone.');
$thrown(static fn () => $repository->save($normalizer->denormalize(['lines' => [$data['lines'][0], $data['lines'][0]]] + $data, $model->id, 1, 0), null));
$check($versions() === $before, 'A failed save of the model leaves its kits alone.');
$repository->save($normalizer->denormalize(['name' => 'Kits 2'] + $data, $model->id, 1, 0), null);
$check($versions() === [
    [KitStatus::ToResync, $before[0][1] + 1],
    [KitStatus::Error, $before[1][1] + 1],
    $before[2],
    [KitStatus::New, $before[3][1] + 1],
], 'A model saved with a change: only its own kits, by the rule of the kit.');
$read->changeParameters([]);
$check($thrown(static fn () => $kits->save($read)) instanceof KitChangedException, 'A form opened before the model was saved must be refused.');

// What a kit needs to know about the models.
$check($repository->activeModels() === [$model->id => 'Kits 2'], 'Only the active models take new kits.');
$fixed = ['resolver' => ['type' => 'fixed', 'productId' => 777, 'combinationId' => null]] + $data['lines'][0];
$table = ['resolver' => ['type' => 'table', 'attributeGroupIds' => [1], 'cells' => [['attributeIds' => [1 => 11], 'productId' => 778, 'combinationId' => null]]]] + $data['lines'][0];
$off = ['code' => 'off', 'active' => false, 'resolver' => ['type' => 'fixed', 'productId' => 779, 'combinationId' => null]] + $data['lines'][0];
$repository->save($normalizer->denormalize(['name' => 'Fixed', 'lines' => [$fixed, $off]] + $data), null);
$repository->save($normalizer->denormalize(['name' => 'Table', 'lines' => [$table]] + $data), null);
$check([$repository->modelsUsing(777), $repository->modelsUsing(778), $repository->modelsUsing(779), $repository->modelsUsing(77)] === [['Fixed'], ['Table'], [], []], 'Models that use a product, in their active lines.');

// Damaged data: named, and the kit can still be detached.
foreach ([['parameters' => '{'], ['parameters' => '"x"'], ['parameters' => '{"A":"x"}'], ['status' => 'old']] as $damage) {
    $connection->update('ps_' . TableNames::KIT, $damage, ['id_product' => 505]);
    $check($thrown(static fn () => $kits->find(505)) instanceof DamagedKitException, 'Damaged kit: ' . json_encode($damage));
    $connection->update('ps_' . TableNames::KIT, ['parameters' => '{}', 'status' => 'new'], ['id_product' => 505]);
}

$connection->deleteDeadlock = true;
$check($thrown(static fn () => $kits->remove(505)) instanceof KitBusyException, 'A deadlock is something to try again.');
$connection->deleteDeadlock = false;
$connection->update('ps_' . TableNames::KIT, ['parameters' => '{'], ['id_product' => 505]);
$kits->remove(505);
$check($kits->find(505) === null && $thrown(static fn () => $kits->remove(505)) instanceof KitNotFoundException, 'Detach, once.');

// Kits grid: a name in one language, a name in no language, a product that was deleted.
foreach (['product_attribute', 'product_lang', 'product'] as $table) {
    $connection->executeStatement("DELETE FROM ps_$table");
}

$insert = static function (string $table, array $row) use ($connection): void {
    $connection->insert('ps_' . $table, $row);
};
$insert('product', ['id_product' => 501, 'id_shop_default' => 1]);
$insert('product', ['id_product' => 503, 'id_shop_default' => 1]);
$insert('product_lang', ['id_product' => 501, 'id_shop' => 1, 'id_lang' => 2, 'name' => 'Kit 100%']);
$insert('product_lang', ['id_product' => 501, 'id_shop' => 1, 'id_lang' => 1, 'name' => 'Other language']);
$insert('product_attribute', ['id_product' => 501, 'id_product_attribute' => 1]);
$insert('product_attribute', ['id_product' => 501, 'id_product_attribute' => 2]);
$grid = new KitQueryBuilder($connection, 'ps_', 2);
$list = static function (array $filters = [], ?string $orderBy = null, ?string $orderWay = null, ?int $limit = null, ?int $offset = null) use ($grid, $criteria): array {
    $search = $criteria($filters, $orderBy, $orderWay, $limit, $offset);
    $select = $grid->getSearchQueryBuilder($search);
    $total = $grid->getCountQueryBuilder($search);
    $connection = $select->getConnection();

    return [
        array_map(
            static fn (array $row): array => [(int) $row['id_product'], $row['product_name'], $row['model_name'], (int) $row['combinations'], $row['status']],
            $connection->fetchAllAssociative($select->getSQL(), $select->getParameters())
        ),
        (int) $connection->fetchOne($total->getSQL(), $total->getParameters()),
    ];
};
$rows = [
    501 => [501, 'Kit 100%', 'Kits 2', 2, 'to_resync'],
    502 => [502, null, 'Kits 2', 0, 'error'],
    503 => [503, null, 'Others', 0, 'synced'],
];
$check($list() === [array_values($rows), 3], 'The kits grid shows every kit, whatever its product has become.');
$check($list(['product_name' => '%']) === [[$rows[501]], 1], 'Filter by product, % being an ordinary character.');
$check($list(['model_name' => 'Oth']) === [[$rows[503]], 1], 'Filter by model.');
$check($list(['status' => 'error', 'product_name' => '', 'unknown' => 'x']) === [[$rows[502]], 1], 'Filter by status; empty and unknown filters are ignored.');
$check($list(['id_product' => '502']) === [[$rows[502]], 1], 'Filter by product ID.');
$check($list([], 'combinations', 'desc', 2, 0) === [[$rows[501], $rows[502]], 3], 'Sort by a computed column, then by product ID.');
$check($list([], 'model_name', 'desc', 1, 1) === [[$rows[501]], 3], 'Sort by model, second page.');
$check($list([], 'status; DROP TABLE x', 'asc, 1') === [array_values($rows), 3], 'An unknown sort column or order is ignored.');

echo "OK: $checks database checks (DBAL $dbal)\n";
