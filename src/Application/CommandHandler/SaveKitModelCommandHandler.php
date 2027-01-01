<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\CommandHandler;

use DrSoftFr\Module\KitBuilder\Application\Command\SaveKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Application\Port\MultistoreCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Service\ModelChecker;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;

final class SaveKitModelCommandHandler
{
    public function __construct(
        private readonly KitModelRepositoryInterface $repository,
        private readonly ModelChecker $checker,
        private readonly MultistoreCheckerInterface $multistore
    ) {
    }

    /**
     * @throws MultistoreEnabledException
     * @throws InvalidModelException
     * @throws ModelChangedException
     * @throws ModelBusyException
     */
    public function __invoke(SaveKitModelCommand $command): KitModel
    {
        if ($this->multistore->isEnabled()) {
            throw MultistoreEnabledException::create();
        }

        $issues = $this->checker->check($command->model);

        if (Issue::hasError($issues)) {
            throw new InvalidModelException($issues, $command->model);
        }

        return $this->repository->save($command->model, $command->employeeId, $command->creationKey);
    }
}
