<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use DrSoftFr\Module\KitBuilder\Application\Command\DeleteKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Command\DuplicateKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\DeleteKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\DuplicateKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Infrastructure\Asset\AssetManifest;
use DrSoftFr\Module\KitBuilder\UI\Admin\Grid\Filters\KitModelFilters;
use DrSoftFr\Module\KitBuilder\UI\Admin\Presenter\ModelEditorPresenter;
use drsoftfrkitbuilder;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController;
use PrestaShopBundle\Security\Annotation\AdminSecurity;
use PrestaShopLogger;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Kit models: the rules (specification §9.1).
 */
final class ModelController extends FrameworkBundleAdminController
{
    use ModelActionTrait;
    use ModulePageTrait;

    public const TAB_CLASS_NAME = 'AdminDrSoftFrKitBuilderModel';

    public function __construct(
        drsoftfrkitbuilder $module,
        AssetManifest $assetManifest,
        private readonly GridFactoryInterface $gridFactory,
        private readonly DuplicateKitModelCommandHandler $duplicate,
        private readonly DeleteKitModelCommandHandler $delete,
        private readonly KitModelRepositoryInterface $repository,
        private readonly ModelEditorPresenter $presenter,
        TranslatorInterface $translator
    ) {
        $this->translator = $translator;
        $this->initModulePage($module, $assetManifest);
    }

    /**
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function indexAction(KitModelFilters $filters): Response
    {
        return $this->renderPage('model/index.html.twig', 'models', [
            'modelGrid' => $this->presentGrid($this->gridFactory->getGrid($filters)),
            'assets' => $this->assetManifest->entry('src/js/admin/model/index.js'),
        ]);
    }

    /**
     * Without the right to update, the page only shows the model.
     *
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function editAction(int $id): Response
    {
        try {
            $model = $this->repository->find($id) ?? throw ModelNotFoundException::forModel($id);
        } catch (DomainException $e) {
            $this->addFlash('error', $this->errorMessage($e));

            return $this->redirectToRoute('admin_drsoft_fr_kit_builder_model_index');
        }

        return $this->renderPage('model/edit.html.twig', 'models', [
            'editor' => $this->presenter->page($model, $this->languageId()) + [
                'readOnly' => !$this->isGranted('update', self::TAB_CLASS_NAME),
                'urls' => [
                    'index' => $this->generateUrl('admin_drsoft_fr_kit_builder_model_index'),
                    'save' => $this->generateUrl('admin_drsoft_fr_kit_builder_model_save', ['id' => $id]),
                    'check' => $this->generateUrl('admin_drsoft_fr_kit_builder_model_check', ['id' => $id]),
                    'products' => $this->generateUrl('admin_drsoft_fr_kit_builder_model_products'),
                ],
            ],
            'assets' => $this->assetManifest->entry('src/js/admin/model/form/index.js'),
        ]);
    }

    /**
     * @AdminSecurity("is_granted('create', request.get('_legacy_controller'))", redirectRoute="admin_drsoft_fr_kit_builder_model_index")
     */
    public function duplicateAction(int $id): RedirectResponse
    {
        try {
            $copy = ($this->duplicate)(new DuplicateKitModelCommand($id, $this->translate('(copy)'), $this->employeeId()));
            $this->addFlash('success', $this->translate('The kit model was duplicated: the copy has the ID %id%.', ['%id%' => $copy->id]));
        } catch (DomainException|ApplicationException $e) {
            $this->addFlash('error', $this->errorMessage($e));
        }

        return $this->redirectToRoute('admin_drsoft_fr_kit_builder_model_index');
    }

    /**
     * @AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute="admin_drsoft_fr_kit_builder_model_index")
     */
    public function deleteAction(int $id): RedirectResponse
    {
        try {
            $deleted = ($this->delete)(new DeleteKitModelCommand($id));
            // The revisions, which name their author, are deleted too: this is the only trace left.
            PrestaShopLogger::addLog(
                sprintf('drsoftfrkitbuilder - kit model deleted: "%s", revision %d', $deleted->name, $deleted->revision),
                1,
                null,
                'KitModel',
                $deleted->id,
                true,
                $this->employeeId()
            );
            $this->addFlash('success', $this->translate('The kit model was deleted.'));
        } catch (DomainException|ApplicationException $e) {
            $this->addFlash('error', $this->errorMessage($e));
        }

        return $this->redirectToRoute('admin_drsoft_fr_kit_builder_model_index');
    }
}
