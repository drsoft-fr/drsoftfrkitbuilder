<?php

declare(strict_types=1);

/*
 * Checks that need no PrestaShop: run with `make test`, after `make build`.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use DrSoftFr\Module\KitBuilder\Infrastructure\Asset\AssetManifest;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\TableNames;

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    ++$checks;
    if (!$ok) {
        throw new RuntimeException($message);
    }
};

$root = dirname(__DIR__, 2);
$sqlDir = $root . '/src/Infrastructure/Install/Resources/sql/';
$install = (string) file_get_contents($sqlDir . 'install.sql');
$uninstall = (string) file_get_contents($sqlDir . 'uninstall.sql');

preg_match_all('/CREATE TABLE IF NOT EXISTS `_DB_PREFIX_([a-z_]+)`/', $install, $created);
preg_match_all('/DROP TABLE IF EXISTS `_DB_PREFIX_([a-z_]+)`/', $uninstall, $dropped);
preg_match_all('/REFERENCES `_DB_PREFIX_([a-z_]+)`/', $install, $referenced);

$check($created[1] === TableNames::ALL, 'install.sql must create every table of TableNames::ALL, in that order.');
$check(array_reverse($dropped[1]) === TableNames::ALL, 'uninstall.sql must drop every table, in reverse order.');
$check(array_diff($referenced[1], TableNames::ALL) === [], 'Foreign keys must reference module tables only.');
// Never _MYSQL_ENGINE_: on a shop set to MyISAM, foreign keys and transactions would be ignored without any error.
$check(substr_count($install, ') ENGINE = InnoDB') === count(TableNames::ALL) && !str_contains($install, '_MYSQL_ENGINE_'), 'Every table must use InnoDB.');

foreach (preg_split('/;\s*[\r\n]+/', trim($install)) as $statement) {
    $check(1 === substr_count($statement, 'CREATE TABLE'), 'Each install statement must create one table.');
}

foreach (TableNames::ALL as $position => $table) {
    preg_match('/CREATE TABLE IF NOT EXISTS `_DB_PREFIX_' . $table . '`(.*?)\) ENGINE/s', $install, $body);
    preg_match_all('/REFERENCES `_DB_PREFIX_([a-z_]+)`/', $body[1] ?? '', $parents);

    foreach ($parents[1] as $parent) {
        $check(array_search($parent, TableNames::ALL, true) < $position, "$table must be created after $parent.");
    }
}

$tableBody = static function (string $table) use ($install): string {
    preg_match('/CREATE TABLE IF NOT EXISTS `_DB_PREFIX_' . $table . '`(.*?)\) ENGINE/s', $install, $body);

    return $body[1] ?? '';
};
$check(str_contains($tableBody(TableNames::MODEL_OPTION_VALUE), '(`id_model_option`, `code`)'), 'Value codes must be unique per option (references).');
$check(!str_contains($tableBody(TableNames::MODEL_OPTION_VALUE), 'is_default'), 'The default value is held by the option, so there is at most one.');
$check(str_contains($tableBody(TableNames::KIT_COMBINATION), '(`id_kit`, `signature`)'), 'Signatures must be unique per kit.');
$check(str_contains($tableBody(TableNames::KIT_COMBINATION), 'UNIQUE KEY `uniq_dfkb_kc_combination` (`id_product_attribute`)'), 'A combination belongs to one kit.');
$check(str_contains($tableBody(TableNames::ORDER_COMPOSITION), '(`id_order_detail`, `id_product`, `id_product_attribute`)'), 'An order snapshot must not be stored twice.');
$check(!str_contains($tableBody(TableNames::SYNC_LOG), 'FOREIGN KEY'), 'The sync log is an audit trail: deleting a kit must not delete it.');
$check(str_contains($tableBody(TableNames::MODEL), '`lock_version`') && str_contains($tableBody(TableNames::KIT), '`lock_version`'), 'Models and kits need an optimistic lock.');

$tmp = sys_get_temp_dir() . '/drsoftfrkitbuilder-manifest-' . getmypid() . '.json';
file_put_contents($tmp, json_encode([
    'src/js/admin/common/index.js' => [
        'file' => 'js/admin-common-abc.js',
        'css' => ['css/admin-common-def.css'],
        'imports' => ['_shared-1.js'],
        'isEntry' => true,
    ],
    '_shared-1.js' => ['file' => 'js/shared-1.js', 'css' => ['css/shared-1.css'], 'imports' => ['src/js/admin/common/index.js']],
]));
$manifest = new AssetManifest($tmp, '../modules/drsoftfrkitbuilder/views/');
$entry = $manifest->entry('src/js/admin/common/index.js');
$check($entry['js'] === ['../modules/drsoftfrkitbuilder/views/js/admin-common-abc.js'], 'Entry scripts must be prefixed.');
$check($entry['css'] === ['../modules/drsoftfrkitbuilder/views/css/admin-common-def.css', '../modules/drsoftfrkitbuilder/views/css/shared-1.css'], 'Entry styles and styles of imported chunks must be listed once, prefixed.');
$check($manifest->isBuilt(), 'A readable manifest means the assets are built.');
$check($manifest->entry('unknown.js') === ['js' => [], 'css' => []], 'An unknown entry must be empty.');
unlink($tmp);

$missing = new AssetManifest($tmp, '/');
$check($missing->entry('src/js/admin/common/index.js') === ['js' => [], 'css' => []] && !$missing->isBuilt(), 'A missing manifest must not fail and must be reported.');

// MySQL 5.6 limits an index column to 767 bytes: 191 characters in utf8mb4 (specification §4).
preg_match_all('/^CREATE TABLE.*?\) ENGINE/sm', $install, $tables);

foreach ($tables[0] as $table) {
    preg_match_all('/^\s+`(\w+)`\s+VARCHAR\((\d+)\)( CHARACTER SET ascii)?/m', $table, $columns, PREG_SET_ORDER);
    preg_match_all('/KEY(?: `\w+`)? \(([^)]+)\)/', $table, $keys);

    foreach ($columns as $column) {
        $bytes = (int) $column[2] * (isset($column[3]) ? 1 : 4);
        $indexed = str_contains(implode(',', $keys[1]), '`' . $column[1] . '`');
        $check(!$indexed || $bytes <= 767, "Column {$column[1]}: $bytes bytes in an index.");
    }
}

foreach (glob(__DIR__ . '/cases/*.php') as $case) {
    $before = $checks;
    require $case;
    $check($checks > $before, basename($case) . ' must run at least one check.');
}

echo "OK: $checks checks\n";
