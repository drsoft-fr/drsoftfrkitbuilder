<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use Context;
use DrSoftFr\Module\KitBuilder\Application\Command\DeleteKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Command\DuplicateKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\DeleteKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\DuplicateKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\DamagedModelException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelInUseException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Infrastructure\Asset\AssetManifest;
use DrSoftFr\Module\KitBuilder\Shared\Logging\ErrorLogger;
use DrSoftFr\Module\KitBuilder\UI\Admin\Grid\Filters\KitModelFilters;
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
    use ModulePageTrait;

    public const TAB_CLASS_NAME = 'AdminDrSoftFrKitBuilderModel';

    public function __construct(
        drsoftfrkitbuilder $module,
        AssetManifest $assetManifest,
        private readonly GridFactoryInterface $gridFactory,
        private readonly DuplicateKitModelCommandHandler $duplicate,
        private readonly DeleteKitModelCommandHandler $delete,
        private readonly TranslatorInterface $translator
    ) {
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

    private function errorMessage(DomainException|ApplicationException $e): string
    {
        if ($e instanceof DamagedModelException) {
            PrestaShopLogger::addLog(ErrorLogger::fromThrowable(__METHOD__, __LINE__, $e), 3);
        }

        return $this->translate(match (true) {
            $e instanceof ModelInUseException => 'Kits use this model: it cannot be deleted.',
            $e instanceof ModelNotFoundException => 'This kit model no longer exists.',
            $e instanceof ModelBusyException => 'Another save was running. Nothing was changed: try again.',
            $e instanceof MultistoreEnabledException => 'This module does not support multistore: nothing was changed.',
            $e instanceof InvalidModelException => 'This kit model has errors: correct it before you duplicate it.',
            $e instanceof DamagedModelException => 'The stored data of this kit model is damaged. The details are in the PrestaShop logs.',
            default => 'The operation failed: nothing was changed.',
        });
    }

    private function employeeId(): ?int
    {
        $id = (int) (Context::getContext()->employee->id ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function translate(string $message, array $parameters = []): string
    {
        return $this->translator->trans($message, $parameters, drsoftfrkitbuilder::TRANSLATION_DOMAIN);
    }
}
