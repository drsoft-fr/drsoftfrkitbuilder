<?php

declare(strict_types=1);

use DrSoftFr\Module\KitBuilder\Infrastructure\Install\Factory\InstallerFactory;
use DrSoftFr\Module\KitBuilder\Shared\Logging\ErrorLogger;
use DrSoftFr\Module\KitBuilder\UI\Admin\Controller\DiagnosticController;
use DrSoftFr\Module\KitBuilder\UI\Admin\Controller\KitController;
use DrSoftFr\Module\KitBuilder\UI\Admin\Controller\ModelController;
use PrestaShop\PrestaShop\Core\Cache\Clearer\CacheClearerChain;

if (!defined('_PS_VERSION_')) {
    exit;
}

$autoloadPath = __DIR__ . '/vendor/autoload.php';

if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
}

/**
 * Builds and maintains kit products from rules.
 */
class drsoftfrkitbuilder extends Module
{
    public const TRANSLATION_DOMAIN = 'Modules.Drsoftfrkitbuilder.Admin';

    /**
     * @var string Author email
     */
    public $authorEmail;

    /**
     * @var string Module GitHub repository URL
     */
    public $moduleGithubRepositoryUrl;

    /**
     * @var string Module GitHub issues URL
     */
    public $moduleGithubIssuesUrl;

    public function __construct()
    {
        $this->author = 'drSoft.fr';
        $this->bootstrap = true;
        $this->dependencies = [];
        $this->name = 'drsoftfrkitbuilder';
        $this->need_instance = 0;
        // Closed upper bound: 10.x removes FrameworkBundleAdminController (phase 0 note §4).
        $this->ps_versions_compliancy = [
            'min' => '8.1.0',
            'max' => '9.99.99',
        ];
        $this->tab = 'administration';
        // Tab names are stored per language at installation, outside the translation system. The first
        // name is the fallback for the other languages.
        // No tab under "Kit Builder": PrestaShop would copy it as "…_MTR", and its menu hides a name
        // with an underscore from the employees who are not super administrators.
        $this->tabs = [
            [
                'class_name' => KitController::TAB_CLASS_NAME,
                'name' => 'Kit Builder',
                'parent_class_name' => 'AdminCatalog',
                'route_name' => 'admin_drsoft_fr_kit_builder_kit_index',
                'visible' => true,
            ],
            [
                'class_name' => ModelController::TAB_CLASS_NAME,
                'name' => ['en' => 'Kit models', 'fr' => 'Modèles de kit'],
                'parent_class_name' => 'AdminCatalog',
                'route_name' => 'admin_drsoft_fr_kit_builder_model_index',
                'visible' => false,
            ],
            [
                'class_name' => DiagnosticController::TAB_CLASS_NAME,
                'name' => ['en' => 'Diagnostics', 'fr' => 'Diagnostic'],
                'parent_class_name' => 'AdminCatalog',
                'route_name' => 'admin_drsoft_fr_kit_builder_diagnostic_index',
                'visible' => false,
            ],
        ];
        $this->version = '0.1.0';
        $this->authorEmail = 'contact@drsoft.fr';
        $this->moduleGithubRepositoryUrl = 'https://github.com/drsoft-fr/drsoftfrkitbuilder';
        $this->moduleGithubIssuesUrl = 'https://github.com/drsoft-fr/drsoftfrkitbuilder/issues';

        parent::__construct();

        $this->displayName = $this->trans('drSoft.fr Kit Builder', [], self::TRANSLATION_DOMAIN);
        $this->description = $this->trans(
            'Build and maintain kit products from rules: combinations, prices, weights, references and component stock.',
            [],
            self::TRANSLATION_DOMAIN
        );
        $this->confirmUninstall = $this->trans(
            'Uninstalling deletes all the module data: kit models, kit history and the components of past orders. Kit products and their combinations are kept. To keep the data, disable the module instead. Continue?',
            [],
            self::TRANSLATION_DOMAIN
        );
    }

    /**
     * @return bool
     */
    public function isUsingNewTranslationSystem(): bool
    {
        return true;
    }

    /**
     * Redirects the module configuration link to the kits page.
     */
    public function getContent(): void
    {
        Tools::redirectAdmin(
            $this->context->link->getAdminLink(KitController::TAB_CLASS_NAME)
        );
    }

    /**
     * @return bool
     */
    public function install(): bool
    {
        // v1 supports a single shop only (specification §12).
        if (Shop::isFeatureActive()) {
            $this->_errors[] = $this->trans(
                'This module does not support multistore yet. Disable multistore before installing it.',
                [],
                self::TRANSLATION_DOMAIN
            );

            return false;
        }

        if (!parent::install()) {
            $this->logError(__METHOD__, __LINE__, new RuntimeException('There was an error during the installation.'));
            // parent::install() can fail after it has registered the module (tabs, hooks).
            $this->rollBackInstall();

            return false;
        }

        try {
            InstallerFactory::create()->install($this);
        } catch (Throwable $t) {
            $this->logError(__METHOD__, __LINE__, $t);
            // PrestaShop does not roll back a failed install: the module row, tabs and hooks
            // created by parent::install() would stay and the module would look installed.
            $this->rollBackInstall();

            return false;
        }

        $this->clearCache();

        return true;
    }

    /**
     * Unregisters the module first, then drops its tables: if unregistering fails, the module
     * stays installed with its data; the reverse order could leave an installed module without
     * tables.
     *
     * @return bool
     */
    public function uninstall(): bool
    {
        if (!parent::uninstall()) {
            $this->logError(__METHOD__, __LINE__, new RuntimeException('There was an error during the uninstallation.'));

            return false;
        }

        try {
            InstallerFactory::create()->uninstall($this);
        } catch (Throwable $t) {
            // The module is already unregistered: report the leftover tables, do not fail.
            $this->logError(__METHOD__, __LINE__, $t);
        }

        $this->clearCache();

        return true;
    }

    /**
     * @param bool $force_all
     *
     * @return bool
     */
    public function enable($force_all = false)
    {
        if (!parent::enable($force_all)) {
            $this->logError(__METHOD__, __LINE__, new RuntimeException('An error has occurred when activating the module.'));

            return false;
        }

        $this->clearCache();

        return true;
    }

    /**
     * @param bool $force_all
     *
     * @return bool
     */
    public function disable($force_all = false)
    {
        if (!parent::disable($force_all)) {
            $this->logError(__METHOD__, __LINE__, new RuntimeException('An error has occurred when deactivating the module.'));

            return false;
        }

        $this->clearCache();

        return true;
    }

    /**
     * Clears the Symfony cache so that routes and services of the module are (un)registered.
     */
    private function clearCache(): void
    {
        try {
            $cacheClearerChain = $this->get('prestashop.core.cache.clearer.cache_clearer_chain');

            if ($cacheClearerChain instanceof CacheClearerChain) {
                $cacheClearerChain->clear();
            }
        } catch (Throwable $t) {
            $this->logError(__METHOD__, __LINE__, $t);
        }
    }

    private function rollBackInstall(): void
    {
        try {
            // $this->id is set once parent::install() has inserted the module row
            // (Module::isInstalled() is cached and may be stale here).
            if ($this->id) {
                parent::uninstall();
            }

            InstallerFactory::create()->uninstall($this);
        } catch (Throwable $t) {
            $this->logError(__METHOD__, __LINE__, $t);
        }
    }

    /**
     * Logs an error with the caller's location and adds it to the errors shown by the module manager.
     */
    private function logError(string $method, int $line, Throwable $t): void
    {
        $errorMessage = ErrorLogger::fromThrowable($method, $line, $t);

        PrestaShopLogger::addLog($errorMessage, 3);

        $this->_errors[] = $errorMessage;
    }
}
