<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\CommandHandler;

use DrSoftFr\Module\KitBuilder\Application\Command\DetachKitCommand;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Application\Port\MultistoreCheckerInterface;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitRepositoryInterface;

final class DetachKitCommandHandler
{
    public function __construct(
        private readonly KitRepositoryInterface $kits,
        private readonly MultistoreCheckerInterface $multistore
    ) {
    }

    /**
     * @throws MultistoreEnabledException
     * @throws KitNotFoundException
     * @throws KitBusyException
     */
    public function __invoke(DetachKitCommand $command): void
    {
        if ($this->multistore->isEnabled()) {
            throw MultistoreEnabledException::create();
        }

        $this->kits->remove($command->productId);
    }
}
