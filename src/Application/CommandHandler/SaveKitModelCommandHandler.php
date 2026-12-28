<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\CommandHandler;

use DrSoftFr\Module\KitBuilder\Application\Command\SaveKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\Service\ModelValidator;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;

final class SaveKitModelCommandHandler
{
    public function __construct(
        private readonly KitModelRepositoryInterface $repository,
        private readonly ModelValidator $validator
    ) {
    }

    /**
     * @throws InvalidModelException
     * @throws ModelChangedException
     */
    public function __invoke(SaveKitModelCommand $command): KitModel
    {
        $issues = $this->validator->validate($command->model);

        if (Issue::hasError($issues)) {
            throw new InvalidModelException($issues);
        }

        return $this->repository->save($command->model, $command->employeeId);
    }
}
