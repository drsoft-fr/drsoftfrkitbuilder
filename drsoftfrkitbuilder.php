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
        $this->ps_versions_compliancy = [
            'min' => '8.1.0',
            'max' => _PS_VERSION_,
        ];
        $this->tab = 'administration';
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
                'name' => 'Kit models',
                'parent_class_name' => KitController::TAB_CLASS_NAME,
                'route_name' => 'admin_drsoft_fr_kit_builder_model_index',
                'visible' => false,
            ],
            [
                'class_name' => DiagnosticController::TAB_CLASS_NAME,
                'name' => 'Kit Builder diagnostics',
                'parent_class_name' => KitController::TAB_CLASS_NAME,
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
            'Uninstalling deletes the kit rules and the order compositions stored by the module. Kit products and their combinations are kept. Continue?',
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
            $this->handleException(new Exception('There was an error during the installation.'));

            return false;
        }

        try {
            InstallerFactory::create()->install($this);
        } catch (Throwable $t) {
            $this->handleException($t);

            return false;
        }

        $this->clearCache();

        return true;
    }

    /**
     * @return bool
     */
    public function uninstall(): bool
    {
        try {
            InstallerFactory::create()->uninstall($this);
        } catch (Throwable $t) {
            $this->handleException($t);

            return false;
        }

        if (!parent::uninstall()) {
            $this->handleException(new Exception('There was an error during the uninstallation.'));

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
    public function enable($force_all = false)
    {
        if (!parent::enable($force_all)) {
            $this->handleException(new Exception('An error has occurred when activating the module.'));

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
            $this->handleException(new Exception('An error has occurred when deactivating the module.'));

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
            $this->handleException($t);
        }
    }

    /**
     * Logs an exception and adds it to the module errors shown by the module manager.
     */
    private function handleException(Throwable $t): void
    {
        $errorMessage = ErrorLogger::fromThrowable(__METHOD__, __LINE__, $t);

        PrestaShopLogger::addLog($errorMessage, 3);

        $this->_errors[] = $errorMessage;
    }
}
