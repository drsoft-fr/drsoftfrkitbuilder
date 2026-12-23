<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Install;

use Configuration;
use DrSoftFr\Module\KitBuilder\Infrastructure\Diagnostic\CombinationBenchmark;
use DrSoftFr\PrestaShopModuleHelper\Traits\ExecuteSqlFromFileTrait;
use Module;
use RuntimeException;

/**
 * Creates and removes the module tables and hook registrations.
 */
final class Installer
{
    use ExecuteSqlFromFileTrait;

    private const SQL_DIR = 'src/Infrastructure/Install/Resources/sql/';

    /**
     * Hooks are added with the phase that uses them (docs/ROADMAP.md).
     *
     * @var string[]
     */
    public const HOOKS = [];

    public function install(Module $module): void
    {
        if ([] !== self::HOOKS && !$module->registerHook(self::HOOKS)) {
            throw new RuntimeException('An error occurred when registering the module hooks.');
        }

        if (!$this->executeSqlFromFile($module->getLocalPath() . self::SQL_DIR . 'install.sql')) {
            throw new RuntimeException('An error occurred while creating the module tables.');
        }
    }

    public function uninstall(Module $module): void
    {
        if (!$this->executeSqlFromFile($module->getLocalPath() . self::SQL_DIR . 'uninstall.sql')) {
            throw new RuntimeException('An error occurred while deleting the module tables.');
        }

        Configuration::deleteByName(CombinationBenchmark::JOURNAL_KEY);
    }
}
