<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use DrSoftFr\Module\KitBuilder\Infrastructure\Asset\AssetManifest;
use drsoftfrkitbuilder;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared by the module's back office controllers.
 *
 * Compatibility (docs/PHASE-0-TECHNICAL-CHECKS.md §4): each controller extends
 * FrameworkBundleAdminController directly, never through an intermediate class, because 9.x
 * registers module controllers by matching "extends FrameworkBundleAdminController" in the file.
 * The parent constructor exists in 8.x only and is never called. Services are injected in the
 * constructor, never fetched with $this->get(). No constants here: trait constants need PHP 8.2.
 */
trait ModulePageTrait
{
    private drsoftfrkitbuilder $module;

    private AssetManifest $assetManifest;

    private function initModulePage(drsoftfrkitbuilder $module, AssetManifest $assetManifest): void
    {
        $this->module = $module;
        $this->assetManifest = $assetManifest;
    }

    /**
     * Renders a module page with the variables every module page needs.
     *
     * @param array<string, mixed> $parameters
     */
    private function renderPage(string $template, string $activeTab, array $parameters = []): Response
    {
        return $this->render('@Modules/drsoftfrkitbuilder/src/UI/Admin/View/' . $template, array_merge([
            'module' => $this->module,
            'activeTab' => $activeTab,
            'assets' => $this->assetManifest->entry('src/js/admin/common/index.js'),
            'layoutTitle' => $this->module->displayName,
            'enableSidebar' => false,
        ], $parameters));
    }
}
