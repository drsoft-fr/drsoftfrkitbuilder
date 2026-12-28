<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use Context;
use DrSoftFr\Module\KitBuilder\Infrastructure\Asset\AssetManifest;
use DrSoftFr\Module\KitBuilder\Infrastructure\Diagnostic\CombinationBenchmark;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\InstallationInspector;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\TableNames;
use drsoftfrkitbuilder;
use PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController;
use PrestaShopBundle\Security\Annotation\AdminSecurity;
use Shop;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Environment checks and the combination benchmark (roadmap phase 1).
 */
final class DiagnosticController extends FrameworkBundleAdminController
{
    use ModulePageTrait;

    public const TAB_CLASS_NAME = 'AdminDrSoftFrKitBuilderDiagnostic';

    private const RESULT_SESSION_KEY = 'drsoft_fr_kit_builder.benchmark_result';

    public function __construct(
        drsoftfrkitbuilder $module,
        AssetManifest $assetManifest,
        private readonly InstallationInspector $inspector,
        private readonly CombinationBenchmark $benchmark,
        private readonly TranslatorInterface $translator
    ) {
        $this->initModulePage($module, $assetManifest);
    }

    /**
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function indexAction(Request $request): Response
    {
        // Shown once: the result is removed from the session when read.
        $result = $request->getSession()->remove(self::RESULT_SESSION_KEY);

        return $this->renderPage('diagnostic/index.html.twig', 'diagnostics', [
            'checks' => $this->checks(),
            'benchmarkEnabled' => $this->isBenchmarkEnabled(),
            'defaultCombinations' => CombinationBenchmark::DEFAULT_COMBINATIONS,
            'maxCombinations' => CombinationBenchmark::MAX_COMBINATIONS,
            'result' => is_array($result) ? $result : null,
        ]);
    }

    /**
     * Post/redirect/get: reloading the page shows the result again without running the benchmark.
     *
     * @AdminSecurity("is_granted('create', request.get('_legacy_controller')) && is_granted('delete', request.get('_legacy_controller'))")
     */
    public function benchmarkAction(Request $request): RedirectResponse
    {
        if (!$this->isBenchmarkEnabled()) {
            $this->addFlash('error', $this->translator->trans(
                'The benchmark is available in debug mode only.',
                [],
                drsoftfrkitbuilder::TRANSLATION_DOMAIN
            ));

            return $this->redirectToRoute('admin_drsoft_fr_kit_builder_diagnostic_index');
        }

        @set_time_limit(600);
        $context = Context::getContext();
        $request->getSession()->set(self::RESULT_SESSION_KEY, $this->benchmark->run(
            $request->request->getInt('combinations', CombinationBenchmark::DEFAULT_COMBINATIONS),
            (int) $context->shop->id,
            (int) $context->employee->id
        ));

        return $this->redirectToRoute('admin_drsoft_fr_kit_builder_diagnostic_index');
    }

    /**
     * The benchmark writes to the catalog (then cleans up): never on a shop in production mode.
     */
    private function isBenchmarkEnabled(): bool
    {
        return defined('_PS_MODE_DEV_') && true === _PS_MODE_DEV_;
    }

    /**
     * Labels (and values flagged translateValue) are translation keys, translated in the template.
     *
     * @return array<int, array{label: string, value: string, translateValue: bool, ok: bool}>
     */
    private function checks(): array
    {
        $missingTables = $this->inspector->missingTables();
        $wrongEngine = $this->inspector->tablesWithoutInnoDb();
        $databaseVersion = $this->inspector->installedVersion($this->module->name);
        $leftovers = array_filter($this->benchmark->leftovers());
        $tableCount = count(TableNames::ALL);

        return [
            $this->check('PrestaShop', _PS_VERSION_, false, version_compare(_PS_VERSION_, '8.1.0', '>=')),
            $this->check('PHP', PHP_VERSION, false, PHP_VERSION_ID >= 80100),
            Shop::isFeatureActive()
                ? $this->check('Multistore', 'Enabled (not supported)', true, false)
                : $this->check('Multistore', 'Disabled', true, true),
            [] === $missingTables
                ? $this->check('Module tables', sprintf('%d / %d', $tableCount, $tableCount), false, true)
                : $this->check('Missing tables', implode(', ', $missingTables), false, false),
            [] === $wrongEngine
                ? $this->check('Table engine', 'InnoDB', false, true)
                : $this->check('Tables without InnoDB', implode(', ', $wrongEngine), false, false),
            $this->check('Version in database', $databaseVersion ?? '-', false, $databaseVersion === $this->module->version),
            $this->assetManifest->isBuilt()
                ? $this->check('Back office assets', 'Built', true, true)
                : $this->check('Back office assets', 'Not built', true, false),
            [] === $leftovers
                ? $this->check('Benchmark leftovers', 'None', true, true)
                : $this->check('Benchmark leftovers', (string) json_encode($leftovers), false, false),
        ];
    }

    /**
     * @return array{label: string, value: string, translateValue: bool, ok: bool}
     */
    private function check(string $label, string $value, bool $translateValue, bool $ok): array
    {
        return ['label' => $label, 'value' => $value, 'translateValue' => $translateValue, 'ok' => $ok];
    }
}
