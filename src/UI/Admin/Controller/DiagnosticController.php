<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use Context;
use Db;
use DrSoftFr\Module\KitBuilder\Infrastructure\Asset\AssetManifest;
use DrSoftFr\Module\KitBuilder\Infrastructure\Diagnostic\CombinationBenchmark;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\TableNames;
use drsoftfrkitbuilder;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController;
use PrestaShopBundle\Security\Annotation\AdminSecurity;
use Shop;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Environment checks and the combination benchmark (roadmap phase 1).
 */
final class DiagnosticController extends FrameworkBundleAdminController
{
    use ModulePageTrait;

    public const TAB_CLASS_NAME = 'AdminDrSoftFrKitBuilderDiagnostic';

    public function __construct(
        drsoftfrkitbuilder $module,
        AssetManifest $assetManifest,
        private readonly CommandBusInterface $commandBus
    ) {
        $this->initModulePage($module, $assetManifest);
    }

    /**
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function indexAction(Request $request): Response
    {
        return $this->renderPage('diagnostic/index.html.twig', 'diagnostics', [
            'checks' => $this->checks(),
            'benchmarkEnabled' => $this->isBenchmarkEnabled(),
            'defaultCombinations' => CombinationBenchmark::DEFAULT_COMBINATIONS,
            'maxCombinations' => CombinationBenchmark::MAX_COMBINATIONS,
            'result' => null,
        ]);
    }

    /**
     * @AdminSecurity("is_granted('create', request.get('_legacy_controller')) && is_granted('delete', request.get('_legacy_controller'))")
     */
    public function benchmarkAction(Request $request): Response
    {
        $result = null;

        if (!$this->isBenchmarkEnabled()) {
            $this->addFlash('error', $this->trans('The benchmark is available in debug mode only.', drsoftfrkitbuilder::TRANSLATION_DOMAIN));
        } else {
            @set_time_limit(600);
            $benchmark = new CombinationBenchmark($this->commandBus);
            $result = $benchmark->run(
                (int) $request->request->get('combinations', CombinationBenchmark::DEFAULT_COMBINATIONS),
                (int) Context::getContext()->shop->id
            );
        }

        return $this->renderPage('diagnostic/index.html.twig', 'diagnostics', [
            'checks' => $this->checks(),
            'benchmarkEnabled' => $this->isBenchmarkEnabled(),
            'defaultCombinations' => CombinationBenchmark::DEFAULT_COMBINATIONS,
            'maxCombinations' => CombinationBenchmark::MAX_COMBINATIONS,
            'result' => $result,
        ]);
    }

    /**
     * The benchmark writes to the catalog (then cleans up): never on a shop in production mode.
     */
    private function isBenchmarkEnabled(): bool
    {
        return defined('_PS_MODE_DEV_') && true === _PS_MODE_DEV_;
    }

    /**
     * @return array<int, array{label: string, value: string, ok: bool}>
     */
    private function checks(): array
    {
        $missingTables = [];

        foreach (TableNames::ALL as $table) {
            $found = Db::getInstance()->getValue(
                "SHOW TABLES LIKE '" . pSQL(_DB_PREFIX_ . $table) . "'"
            );

            if (!$found) {
                $missingTables[] = $table;
            }
        }

        $databaseVersion = (string) Db::getInstance()->getValue(
            "SELECT `version` FROM `" . _DB_PREFIX_ . "module` WHERE `name` = '" . pSQL($this->module->name) . "'"
        );

        return [
            [
                'label' => 'PrestaShop',
                'value' => _PS_VERSION_,
                'ok' => version_compare(_PS_VERSION_, '8.1.0', '>='),
            ],
            [
                'label' => 'PHP',
                'value' => PHP_VERSION,
                'ok' => PHP_VERSION_ID >= 80100,
            ],
            [
                'label' => $this->trans('Multistore', drsoftfrkitbuilder::TRANSLATION_DOMAIN),
                'value' => Shop::isFeatureActive()
                    ? $this->trans('Enabled (not supported)', drsoftfrkitbuilder::TRANSLATION_DOMAIN)
                    : $this->trans('Disabled', drsoftfrkitbuilder::TRANSLATION_DOMAIN),
                'ok' => !Shop::isFeatureActive(),
            ],
            [
                'label' => $this->trans('Module tables', drsoftfrkitbuilder::TRANSLATION_DOMAIN),
                'value' => [] === $missingTables
                    ? sprintf('%d / %d', count(TableNames::ALL), count(TableNames::ALL))
                    : $this->trans('Missing:', drsoftfrkitbuilder::TRANSLATION_DOMAIN) . ' ' . implode(', ', $missingTables),
                'ok' => [] === $missingTables,
            ],
            [
                'label' => $this->trans('Version in database', drsoftfrkitbuilder::TRANSLATION_DOMAIN),
                'value' => $databaseVersion,
                'ok' => $databaseVersion === $this->module->version,
            ],
        ];
    }
}
