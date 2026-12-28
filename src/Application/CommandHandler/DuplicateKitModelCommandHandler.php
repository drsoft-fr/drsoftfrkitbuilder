<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\CommandHandler;

use DrSoftFr\Module\KitBuilder\Application\Command\DuplicateKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Command\SaveKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\DamagedModelException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\Service\ModelValidator;

/**
 * The copy is saved like any new model: same checks, first revision.
 */
final class DuplicateKitModelCommandHandler
{
    public function __construct(
        private readonly KitModelRepositoryInterface $repository,
        private readonly SaveKitModelCommandHandler $save
    ) {
    }

    /**
     * @throws ModelNotFoundException
     * @throws DamagedModelException
     * @throws MultistoreEnabledException
     * @throws InvalidModelException
     * @throws ModelChangedException
     * @throws ModelBusyException
     */
    public function __invoke(DuplicateKitModelCommand $command): KitModel
    {
        $model = $this->repository->find($command->modelId)
            ?? throw ModelNotFoundException::forModel($command->modelId);

        $suffix = ' ' . $command->suffix;
        // A long name is cut, never the suffix: the copy must not look like the original.
        $name = mb_substr($model->name, 0, ModelValidator::MAX_LABEL_LENGTH - mb_strlen($suffix)) . $suffix;

        return ($this->save)(new SaveKitModelCommand($model->copyAs($name), $command->employeeId));
    }
}
