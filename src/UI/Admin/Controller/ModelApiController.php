<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use DrSoftFr\Module\KitBuilder\Application\Command\SaveKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\SaveKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelDataException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\DataReader;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelNormalizer;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use DrSoftFr\Module\KitBuilder\UI\Admin\Presenter\ModelEditorPresenter;
use PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController;
use PrestaShopBundle\Security\Annotation\AdminSecurity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * JSON requests of the model editor (specification §9.2).
 *
 * JsonResponse rather than $this->json(): the serializer could turn an empty object into a list.
 */
final class ModelApiController extends FrameworkBundleAdminController
{
    use ModelActionTrait;

    /**
     * In bytes. A model of 5,000 table cells takes about 500 KB.
     */
    private const MAX_REQUEST_SIZE = 2097152;

    public function __construct(
        private readonly KitModelNormalizer $normalizer,
        private readonly SaveKitModelCommandHandler $save,
        private readonly ModelEditorPresenter $presenter,
        TranslatorInterface $translator
    ) {
        $this->translator = $translator;
    }

    /**
     * Body: {"lockVersion": 3, "model": {…}}.
     *
     * @AdminSecurity("is_granted('update', request.get('_legacy_controller'))")
     */
    public function saveAction(Request $request, int $id): JsonResponse
    {
        $body = (string) $request->getContent();

        if (strlen($body) > self::MAX_REQUEST_SIZE) {
            return $this->failure('This kit model is too large. Nothing was saved.', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        try {
            $model = DataReader::read(
                json_decode($body, true, 32),
                fn (DataReader $data): KitModel => $data->object(
                    'model',
                    fn (DataReader $model): KitModel => $this->normalizer->read($model, $id, 0, $data->int('lockVersion'))
                )
            );
        } catch (InvalidModelDataException $e) {
            return $this->failure('The data sent is not valid (%path%). Nothing was saved.', Response::HTTP_BAD_REQUEST, ['%path%' => $e->getMessage()]);
        }

        try {
            $saved = ($this->save)(new SaveKitModelCommand($model, $this->employeeId()));
        } catch (InvalidModelException $e) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->translate('The kit model was not saved: correct the errors below.'),
                'issues' => $this->presenter->issues($e->issues, $this->languageId()),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (DomainException|ApplicationException $e) {
            return new JsonResponse(['success' => false, 'message' => $this->errorMessage($e)], Response::HTTP_CONFLICT);
        }

        return new JsonResponse([
            'success' => true,
            'message' => $this->translate('The kit model was saved.'),
        ] + $this->presenter->model($saved));
    }

    /**
     * @param array<string, string> $parameters
     */
    private function failure(string $message, int $status, array $parameters = []): JsonResponse
    {
        return new JsonResponse(['success' => false, 'message' => $this->translate($message, $parameters)], $status);
    }
}
