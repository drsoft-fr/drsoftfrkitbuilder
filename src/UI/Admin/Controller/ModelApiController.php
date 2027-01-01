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
use DrSoftFr\Module\KitBuilder\Application\Service\ModelChecker;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine\ProductRepository;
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
     * In bytes, for a request and for an imported file. A model of 5,000 table cells takes about 500 KB.
     */
    public const MAX_REQUEST_SIZE = 2097152;

    public function __construct(
        private readonly KitModelNormalizer $normalizer,
        private readonly SaveKitModelCommandHandler $save,
        private readonly ModelChecker $checker,
        private readonly ProductRepository $products,
        private readonly ModelEditorPresenter $presenter,
        TranslatorInterface $translator
    ) {
        $this->translator = $translator;
    }

    /**
     * Body: {"creationKey": "32 hexadecimal digits", "model": {…}}. The page makes the key: the same
     * creation sent twice (double click, lost answer) makes one model.
     *
     * @AdminSecurity("is_granted('create', request.get('_legacy_controller'))")
     */
    public function createAction(Request $request): JsonResponse
    {
        $answer = $this->readAndSave($request, function (DataReader $data): SaveKitModelCommand {
            $key = $data->string('creationKey');

            if (!$this->isCreationKey($key)) {
                throw $data->error('creationKey', '32 hexadecimal digits are expected');
            }

            return new SaveKitModelCommand($data->object('model', $this->normalizer->read(...)), $this->employeeId(), $key);
        });

        // The page goes on as the editor of the model it created.
        return $answer instanceof KitModel ? $this->saved($answer, $this->editorAccess($answer->id)) : $answer;
    }

    /**
     * Body: {"lockVersion": 3, "model": {…}}.
     *
     * @AdminSecurity("is_granted('update', request.get('_legacy_controller'))")
     */
    public function saveAction(Request $request, int $id): JsonResponse
    {
        $answer = $this->readAndSave($request, fn (DataReader $data): SaveKitModelCommand => new SaveKitModelCommand(
            $data->object('model', fn (DataReader $model): KitModel => $this->normalizer->read($model, $id, 0, $data->int('lockVersion'))),
            $this->employeeId()
        ));

        return $answer instanceof KitModel ? $this->saved($answer) : $answer;
    }

    /**
     * Body: {"model": {…}}. Same checks as a save, but nothing is written.
     *
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function checkAction(Request $request): JsonResponse
    {
        $model = $this->read($request, fn (DataReader $data): KitModel => $data->object('model', $this->normalizer->read(...)));

        return $model instanceof JsonResponse ? $model : new JsonResponse([
            'success' => true,
            'issues' => $this->presenter->issues($this->checker->check($model), $model, $this->languageId()),
        ]);
    }

    /**
     * Products to choose from (?search=text), or one product with its combinations (?id=12).
     *
     * @AdminSecurity("is_granted('read', request.get('_legacy_controller'))")
     */
    public function productsAction(Request $request): JsonResponse
    {
        $id = (int) $request->query->get('id', '0');
        $search = trim((string) $request->query->get('search', ''));

        return new JsonResponse([
            'success' => true,
            'products' => match (true) {
                $id > 0 => $this->products->details([$id], $this->languageId()),
                '' !== $search => $this->products->search($search, $this->languageId()),
                default => [],
            },
        ]);
    }

    /**
     * @param callable(DataReader): SaveKitModelCommand $build
     *
     * @return KitModel|JsonResponse The answer to send when the model is not saved
     */
    private function readAndSave(Request $request, callable $build): KitModel|JsonResponse
    {
        $command = $this->read($request, $build);

        if ($command instanceof JsonResponse) {
            return $command;
        }

        try {
            return ($this->save)($command);
        } catch (InvalidModelException $e) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->translate('The kit model was not saved: correct the errors shown above.'),
                'issues' => $this->presenter->issues($e->issues, $e->model, $this->languageId()),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (DomainException|ApplicationException $e) {
            return new JsonResponse(['success' => false, 'message' => $this->errorMessage($e)], Response::HTTP_CONFLICT);
        }
    }

    /**
     * @param array<string, mixed> $more
     */
    private function saved(KitModel $model, array $more = []): JsonResponse
    {
        return new JsonResponse([
            'success' => true,
            'message' => $this->translate('The kit model was saved.'),
        ] + $this->presenter->model($model) + $more);
    }

    /**
     * @template T
     *
     * @param callable(DataReader): T $build
     *
     * @return T|JsonResponse The answer to send when the body cannot be read
     */
    private function read(Request $request, callable $build): mixed
    {
        $body = (string) $request->getContent();

        if (strlen($body) > self::MAX_REQUEST_SIZE) {
            return $this->failure('This kit model is too large. Nothing was saved.', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        try {
            return DataReader::read(json_decode($body, true, 32), $build);
        } catch (InvalidModelDataException $e) {
            return $this->failure('The data sent is not valid (%path%). Nothing was saved.', Response::HTTP_BAD_REQUEST, ['%path%' => $e->getMessage()]);
        }
    }

    /**
     * @param array<string, string> $parameters
     */
    private function failure(string $message, int $status, array $parameters = []): JsonResponse
    {
        return new JsonResponse(['success' => false, 'message' => $this->translate($message, $parameters)], $status);
    }
}
