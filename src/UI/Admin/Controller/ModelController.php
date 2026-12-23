<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use DrSoftFr\Module\KitBuilder\Infrastructure\Asset\AssetManifest;
use drsoftfrkitbuilder;
use PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController;
use PrestaShopBundle\Security\Annotation\AdminSecurity;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kit models: the rules (specification §9.1). Phase 1: empty page.
 */
final class ModelController extends FrameworkBundleAdminController
{
    use ModulePageTrait;

    public const TAB_CLASS_NAME = 'AdminDrSoftFrKitBuilderModel';

    public function __construct(drsoftfrkitbuilder $module, AssetManifest $assetManifest)
    {
        $this->initModulePage($module, $assetManifest);
    }

    /**
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function indexAction(): Response
    {
        return $this->renderPage('model/index.html.twig', 'models');
    }
}
