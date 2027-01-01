<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use DrSoftFr\Module\KitBuilder\Application\Command\ImportKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\ImportKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelDataException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\MissingCatalogItemsException;
use DrSoftFr\Module\KitBuilder\Application\Service\ModelExporter;
use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Infrastructure\Asset\AssetManifest;
use DrSoftFr\Module\KitBuilder\UI\Admin\Presenter\ModelEditorPresenter;
use drsoftfrkitbuilder;
use PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController;
use PrestaShopBundle\Security\Annotation\AdminSecurity;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Export and import of a kit model (specification §9.6).
 *
 * @phpstan-import-type Problem from MissingCatalogItemsException
 */
final class ModelFileController extends FrameworkBundleAdminController
{
    use ModelActionTrait;
    use ModulePageTrait;

    public function __construct(
        drsoftfrkitbuilder $module,
        AssetManifest $assetManifest,
        private readonly KitModelRepositoryInterface $repository,
        private readonly ModelExporter $exporter,
        private readonly ImportKitModelCommandHandler $import,
        private readonly ModelEditorPresenter $presenter,
        TranslatorInterface $translator
    ) {
        $this->translator = $translator;
        $this->initModulePage($module, $assetManifest);
    }

    /**
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function exportAction(int $id): Response
    {
        try {
            $model = $this->repository->find($id) ?? throw ModelNotFoundException::forModel($id);
            $json = json_encode($this->exporter->export($model), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (MissingCatalogItemsException $e) {
            // IDs only, no name: PrestaShop does not escape these messages.
            $this->addFlash('error', $this->translate(
                'This kit model was not exported: it uses items that the shop no longer has. Correct it first. %items%',
                ['%items%' => implode(' ; ', $this->describeItems($e->items))]
            ));

            return $this->redirectToRoute('admin_drsoft_fr_kit_builder_model_index');
        } catch (DomainException $e) {
            $this->addFlash('error', $this->errorMessage($e));

            return $this->redirectToRoute('admin_drsoft_fr_kit_builder_model_index');
        }

        return new Response($json, Response::HTTP_OK, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => sprintf('attachment; filename="kit-model-%d-revision-%d.json"', $id, $model->revision),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @AdminSecurity("is_granted('create', request.get('_legacy_controller'))", redirectRoute="admin_drsoft_fr_kit_builder_model_index")
     */
    public function importAction(): Response
    {
        return $this->renderImport($this->newCreationKey());
    }

    /**
     * Always makes a new model, never changes another one.
     *
     * @AdminSecurity("is_granted('create', request.get('_legacy_controller'))", redirectRoute="admin_drsoft_fr_kit_builder_model_index")
     */
    public function importFileAction(Request $request): Response
    {
        $pageKey = $request->request->get('creationKey');

        if (!is_string($pageKey) || !$this->isCreationKey($pageKey)) {
            // PHP drops the whole form when it is larger than post_max_size.
            return $this->renderImport($this->newCreationKey(), $this->translate('The form was not received entirely: the file may be too large. Nothing was imported.'));
        }

        $file = $request->files->get('file');

        if (!$file instanceof UploadedFile || UPLOAD_ERR_NO_FILE === $file->getError()) {
            return $this->renderImport($pageKey, $this->translate('Choose a file.'));
        }

        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($file->isValid() && $file->getSize() > ModelApiController::MAX_REQUEST_SIZE)) {
            return $this->renderImport($pageKey, $this->translate('This file is too large. Nothing was imported.'));
        }

        if (!$file->isValid()) {
            return $this->renderImport($pageKey, $this->translate('The file could not be received. Nothing was imported.'));
        }

        $json = (string) file_get_contents($file->getPathname());

        try {
            $model = ($this->import)(new ImportKitModelCommand(
                json_decode($json, true, 32),
                $this->employeeId(),
                // The file is part of the key: after "Back", another file must not replace the first model.
                md5($pageKey . $json)
            ));
        } catch (InvalidModelDataException $e) {
            return $this->renderImport($pageKey, $this->translate(
                'This file is not a kit model exported by this module, or it was changed (%path%). Nothing was imported.',
                ['%path%' => $e->getMessage()]
            ));
        } catch (MissingCatalogItemsException $e) {
            return $this->renderImport(
                $pageKey,
                $this->translate('Nothing was imported: this shop does not have everything that the kit model uses. Correct the shop, then import the file again.'),
                $this->describeItems($e->items)
            );
        } catch (InvalidModelException $e) {
            return $this->renderImport(
                $pageKey,
                $this->translate('Nothing was imported: this kit model has errors.'),
                array_map(
                    static fn (array $issue): string => ('' === $issue['place'] ? '' : $issue['place'] . ' – ') . $issue['message'],
                    array_filter($this->presenter->issues($e->issues, $e->model, $this->languageId()), static fn (array $issue): bool => 'error' === $issue['severity'])
                )
            );
        } catch (ModelChangedException) {
            // With the same key, the same file would be refused again and again.
            return $this->renderImport($this->newCreationKey(), $this->translate(
                'This file was already imported from this page, and its kit model was changed since. Nothing was imported: choose the file again to make another kit model.'
            ));
        } catch (DomainException|ApplicationException $e) {
            return $this->renderImport($pageKey, $this->errorMessage($e));
        }

        $this->addFlash('success', $this->translate('The kit model was imported.'));

        return $this->redirectToRoute('admin_drsoft_fr_kit_builder_model_edit', ['id' => $model->id]);
    }

    private function newCreationKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @param string $creationKey The same file sent twice from the same page makes one model
     * @param string[] $details
     */
    private function renderImport(string $creationKey, ?string $error = null, array $details = []): Response
    {
        return $this->renderPage('model/import.html.twig', 'models', [
            'creationKey' => $creationKey,
            'error' => $error,
            'details' => $details,
        ]);
    }

    /**
     * @param Problem[] $items
     *
     * @return string[]
     */
    private function describeItems(array $items): array
    {
        return array_map(function (array $item): string {
            $values = ['%name%' => $item['name'], '%parent%' => $item['parent']];
            $text = match (true) {
                MissingCatalogItemsException::GROUP === $item['type'] => $this->translate('Attribute group "%name%"', $values),
                MissingCatalogItemsException::ATTRIBUTE === $item['type'] => $this->translate('Value "%name%" of the attribute group "%parent%"', $values),
                MissingCatalogItemsException::COMBINATION === $item['type'] => $this->translate('Combination "%name%" of the product "%parent%"', $values),
                '' === trim($item['parent']) => $this->translate('Product "%name%"', $values),
                default => $this->translate('Product "%name%", reference "%parent%"', $values),
            };

            return $item['ambiguous'] ? $this->translate('%item%: not clear, several items match', ['%item%' => $text]) : $text;
        }, $items);
    }
}
