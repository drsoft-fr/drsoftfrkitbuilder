<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\CommandHandler;

use DrSoftFr\Module\KitBuilder\Application\Command\DeleteKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Application\Port\MultistoreCheckerInterface;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelInUseException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;

final class DeleteKitModelCommandHandler
{
    public function __construct(
        private readonly KitModelRepositoryInterface $repository,
        private readonly MultistoreCheckerInterface $multistore
    ) {
    }

    /**
     * @throws MultistoreEnabledException
     * @throws ModelNotFoundException
     * @throws ModelInUseException
     * @throws ModelBusyException
     */
    public function __invoke(DeleteKitModelCommand $command): void
    {
        if ($this->multistore->isEnabled()) {
            throw MultistoreEnabledException::create();
        }

        $this->repository->delete($command->modelId);
    }
}
