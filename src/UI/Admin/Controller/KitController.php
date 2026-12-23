<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use DrSoftFr\Module\KitBuilder\Infrastructure\Asset\AssetManifest;
use drsoftfrkitbuilder;
use PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController;
use PrestaShopBundle\Security\Annotation\AdminSecurity;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kits: products managed by a kit model (specification §9.3). Phase 1: empty page.
 */
final class KitController extends FrameworkBundleAdminController
{
    use ModulePageTrait;

    public const TAB_CLASS_NAME = 'AdminDrSoftFrKitBuilderKit';

    public function __construct(drsoftfrkitbuilder $module, AssetManifest $assetManifest)
    {
        $this->initModulePage($module, $assetManifest);
    }

    /**
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function indexAction(): Response
    {
        return $this->renderPage('kit/index.html.twig', 'kits');
    }
}
