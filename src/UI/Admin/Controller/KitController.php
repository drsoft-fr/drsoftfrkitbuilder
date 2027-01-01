<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use Context;
use DrSoftFr\Module\KitBuilder\Application\Command\AdoptKitCommand;
use DrSoftFr\Module\KitBuilder\Application\Command\ChangeKitParametersCommand;
use DrSoftFr\Module\KitBuilder\Application\Command\DetachKitCommand;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\AdoptKitCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\ChangeKitParametersCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\DetachKitCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\InactiveModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\InvalidKitParametersException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\ProductIsComponentException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\ProductNotFoundException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\ProductWithoutCombinationsException;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Application\Port\KitModelReaderInterface;
use DrSoftFr\Module\KitBuilder\Domain\Entity\Kit;
use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\DamagedKitException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\ProductAlreadyKitException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\DamagedModelException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Infrastructure\Asset\AssetManifest;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine\ProductRepository;
use DrSoftFr\Module\KitBuilder\Shared\Logging\ErrorLogger;
use DrSoftFr\Module\KitBuilder\UI\Admin\Grid\Filters\KitFilters;
use DrSoftFr\Module\KitBuilder\UI\Admin\Presenter\KitPresenter;
use drsoftfrkitbuilder;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController;
use PrestaShopBundle\Security\Annotation\AdminSecurity;
use PrestaShopLogger;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Kits: products managed by a kit model (specification §9.3, §9.4).
 */
final class KitController extends FrameworkBundleAdminController
{
    use AdminActionTrait;
    use ModulePageTrait;

    public const TAB_CLASS_NAME = 'AdminDrSoftFrKitBuilderKit';

    public function __construct(
        drsoftfrkitbuilder $module,
        AssetManifest $assetManifest,
        private readonly GridFactoryInterface $gridFactory,
        private readonly KitRepositoryInterface $kits,
        private readonly KitModelRepositoryInterface $models,
        private readonly KitModelReaderInterface $modelReader,
        private readonly ProductRepository $products,
        private readonly AdoptKitCommandHandler $adopt,
        private readonly ChangeKitParametersCommandHandler $changeParameters,
        private readonly DetachKitCommandHandler $detach,
        private readonly KitPresenter $presenter,
        TranslatorInterface $translator
    ) {
        $this->translator = $translator;
        $this->initModulePage($module, $assetManifest);
    }

    /**
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function indexAction(KitFilters $filters): Response
    {
        return $this->renderPage('kit/index.html.twig', 'kits', [
            'kitGrid' => $this->presentGrid($this->gridFactory->getGrid($filters)),
            'assets' => $this->assetManifest->entry('src/js/admin/kit/index.js'),
            'layoutHeaderToolbarBtn' => $this->isGranted('create', self::TAB_CLASS_NAME) ? [
                'add' => [
                    'href' => $this->generateUrl('admin_drsoft_fr_kit_builder_kit_new'),
                    'desc' => $this->translate('Attach a product'),
                    'icon' => 'add_circle_outline',
                ],
            ] : [],
        ]);
    }

    /**
     * @AdminSecurity("is_granted('create', request.get('_legacy_controller'))", redirectRoute="admin_drsoft_fr_kit_builder_kit_index")
     */
    public function newAction(): Response
    {
        return $this->renderNew();
    }

    /**
     * Sent with POST like the rest of the form, so that the chosen model is kept. Writes nothing.
     *
     * @AdminSecurity("is_granted('create', request.get('_legacy_controller'))", redirectRoute="admin_drsoft_fr_kit_builder_kit_index")
     */
    public function searchAction(Request $request): Response
    {
        return $this->renderNew($this->text($request, 'search'), 0, (int) $this->text($request, 'model'));
    }

    /**
     * @AdminSecurity("is_granted('create', request.get('_legacy_controller'))", redirectRoute="admin_drsoft_fr_kit_builder_kit_index")
     */
    public function adoptAction(Request $request): Response
    {
        $productId = (int) $this->text($request, 'product');
        $modelId = (int) $this->text($request, 'model');

        try {
            ($this->adopt)(new AdoptKitCommand($productId, $modelId));
            $this->log(sprintf('kit attached to the model %d', $modelId), $productId);
            $this->addFlash('success', $this->translate('The product is attached to the kit model. Nothing has changed in the shop.'));
        } catch (ProductAlreadyKitException $e) {
            // Also the answer to a double click: the page of the kit shows what is stored.
            $this->addFlash('warning', $this->errorMessage($e));
        } catch (DomainException|ApplicationException $e) {
            return $this->renderNew($this->text($request, 'search'), $productId, $modelId, $this->errorMessage($e));
        }

        return $this->redirectToRoute('admin_drsoft_fr_kit_builder_kit_edit', ['productId' => $productId]);
    }

    /**
     * Without the right to update, the page only shows the kit.
     *
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function editAction(int $productId): Response
    {
        return $this->renderEdit($productId);
    }

    /**
     * @AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute="admin_drsoft_fr_kit_builder_kit_index")
     */
    public function parametersAction(Request $request, int $productId): Response
    {
        $texts = $this->parameterTexts($request);
        $lockVersion = (int) $this->text($request, 'lockVersion');
        // An empty field means the value of the model. French keyboards give a comma.
        $parameters = array_map(
            static fn (string $text): string => str_replace(',', '.', $text),
            array_filter($texts, static fn (string $text): bool => '' !== $text)
        );

        try {
            $command = new ChangeKitParametersCommand($productId, (int) $this->text($request, 'model'), $lockVersion, $parameters);

            if (($this->changeParameters)($command)) {
                $this->log('kit parameters changed: ' . json_encode($parameters, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT), $productId);
            }

            $this->addFlash('success', $this->translate('The parameters were saved. Nothing has changed in the shop.'));
        } catch (InvalidKitParametersException $e) {
            return $this->renderEdit($productId, $e, $texts, $lockVersion);
        } catch (DomainException|ApplicationException $e) {
            $this->addFlash('error', $this->errorMessage($e));
        }

        return $this->redirectToRoute('admin_drsoft_fr_kit_builder_kit_edit', ['productId' => $productId]);
    }

    /**
     * @AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute="admin_drsoft_fr_kit_builder_kit_index")
     */
    public function detachAction(int $productId): RedirectResponse
    {
        try {
            ($this->detach)(new DetachKitCommand($productId));
            $this->log('kit detached', $productId);
            $this->addFlash('success', $this->translate('The product is detached. Its combinations stay as they are.'));
        } catch (DomainException|ApplicationException $e) {
            $this->addFlash('error', $this->errorMessage($e));
        }

        return $this->redirectToRoute('admin_drsoft_fr_kit_builder_kit_index');
    }

    private function renderNew(string $search = '', int $productId = 0, int $modelId = 0, ?string $error = null): Response
    {
        return $this->renderPage('kit/new.html.twig', 'kits', [
            'search' => $search,
            'products' => '' === $search ? [] : $this->products->search($search, $this->languageId()),
            'searchLimit' => ProductRepository::SEARCH_LIMIT,
            'models' => $this->modelReader->activeModels(),
            'productId' => $productId,
            'modelId' => $modelId,
            'error' => $error,
        ]);
    }

    /**
     * @param InvalidKitParametersException|null $error Values refused: they are shown again, to be corrected
     * @param array<string, string> $texts Values that were sent
     * @param int $lockVersion Version they were based on: a newer one would hide a change made meanwhile
     */
    private function renderEdit(
        int $productId,
        ?InvalidKitParametersException $error = null,
        array $texts = [],
        int $lockVersion = 0
    ): Response {
        try {
            $kit = $this->kits->find($productId) ?? throw KitNotFoundException::forProduct($productId);
            $model = $this->models->find($kit->modelId) ?? throw ModelNotFoundException::forModel($kit->modelId);
        } catch (DomainException $e) {
            $this->addFlash('error', $this->errorMessage($e));

            return $this->redirectToRoute('admin_drsoft_fr_kit_builder_kit_index');
        }

        $product = $this->products->details([$productId], $this->languageId())[0] ?? null;

        return $this->renderPage('kit/edit.html.twig', 'kits', [
            'kit' => $kit,
            'model' => $model,
            'status' => $this->presenter->status($kit->status()),
            'product' => $product,
            'productName' => $this->presenter->productName($productId, $product['name'] ?? null),
            'productUrl' => $this->productUrl($productId),
            'values' => null === $error ? $this->storedTexts($kit) : $texts,
            'lockVersion' => null === $error ? $kit->lockVersion : $lockVersion,
            'invalid' => $error?->codes ?? [],
            'error' => null === $error ? null : $this->errorMessage($error),
            'readOnly' => !$this->isGranted('update', self::TAB_CLASS_NAME),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function storedTexts(Kit $kit): array
    {
        $texts = [];

        foreach ($kit->parameters() as $code => $value) {
            $texts[$code] = $value->toString();
        }

        return $texts;
    }

    /**
     * @return array<string, string>
     */
    private function parameterTexts(Request $request): array
    {
        $texts = [];

        foreach ((array) ($request->request->all()['parameters'] ?? []) as $code => $value) {
            $texts[(string) $code] = is_string($value) ? trim($value) : '?';
        }

        return $texts;
    }

    /**
     * Read from all the fields: get() refuses an array in 9.x and returns it in 8.x.
     */
    private function text(Request $request, string $name): string
    {
        $value = $request->request->all()[$name] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    /**
     * The route of the product page depends on the version of PrestaShop, which knows it.
     */
    private function productUrl(int $productId): string
    {
        return Context::getContext()->link->getAdminLink('AdminProducts', true, ['id_product' => $productId, 'updateproduct' => 1]);
    }

    /**
     * Who did what on a kit: its row only keeps the last values, and detaching deletes it.
     */
    private function log(string $action, int $productId): void
    {
        PrestaShopLogger::addLog('drsoftfrkitbuilder - ' . $action, 1, null, 'Product', $productId, true, $this->employeeId());
    }

    private function errorMessage(DomainException|ApplicationException $e): string
    {
        if ($e instanceof DamagedKitException || $e instanceof DamagedModelException) {
            PrestaShopLogger::addLog(ErrorLogger::fromThrowable(__METHOD__, __LINE__, $e), 3);
        }

        if ($e instanceof ProductIsComponentException) {
            return $this->translate('This product is a component of a kit model (%models%): it cannot be a kit.', [
                '%models%' => implode(', ', $e->modelNames),
            ]);
        }

        return $this->translate(match (true) {
            $e instanceof KitNotFoundException => 'This product is not a kit any more.',
            $e instanceof KitChangedException => 'This kit or its model was changed since you opened it. Nothing was saved: check the values and try again.',
            $e instanceof KitBusyException => 'Another save was running. Nothing was changed: try again.',
            $e instanceof ProductAlreadyKitException => 'This product is already a kit.',
            $e instanceof ProductNotFoundException => 'Choose a product of the shop.',
            $e instanceof ProductWithoutCombinationsException => 'A pack or a virtual product cannot have combinations: it cannot be a kit.',
            $e instanceof InactiveModelException => 'This kit model is disabled: choose another one.',
            $e instanceof InvalidKitParametersException => 'The parameters were not saved: some values are not valid numbers.',
            $e instanceof MultistoreEnabledException => 'This module does not support multistore: nothing was changed.',
            $e instanceof ModelNotFoundException => 'This kit model no longer exists.',
            $e instanceof DamagedKitException => 'The stored data of this kit is damaged. The details are in the PrestaShop logs.',
            $e instanceof DamagedModelException => 'The stored data of this kit model is damaged. The details are in the PrestaShop logs.',
            default => 'The operation failed: nothing was changed.',
        });
    }
}
