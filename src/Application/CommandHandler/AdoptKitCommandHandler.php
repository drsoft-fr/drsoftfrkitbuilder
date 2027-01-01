<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\CommandHandler;

use DrSoftFr\Module\KitBuilder\Application\Command\AdoptKitCommand;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\InactiveModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\ProductIsComponentException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\ProductNotFoundException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\ProductWithoutCombinationsException;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Application\Port\KitModelReaderInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\KitProductCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\MultistoreCheckerInterface;
use DrSoftFr\Module\KitBuilder\Domain\Entity\Kit;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\ProductAlreadyKitException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\DamagedModelException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitRepositoryInterface;

final class AdoptKitCommandHandler
{
    public function __construct(
        private readonly KitRepositoryInterface $kits,
        private readonly KitModelRepositoryInterface $models,
        private readonly KitModelReaderInterface $modelReader,
        private readonly KitProductCheckerInterface $products,
        private readonly MultistoreCheckerInterface $multistore
    ) {
    }

    /**
     * @throws MultistoreEnabledException
     * @throws ModelNotFoundException
     * @throws DamagedModelException
     * @throws InactiveModelException
     * @throws ProductNotFoundException
     * @throws ProductWithoutCombinationsException
     * @throws ProductIsComponentException
     * @throws ProductAlreadyKitException
     * @throws KitBusyException
     */
    public function __invoke(AdoptKitCommand $command): void
    {
        if ($this->multistore->isEnabled()) {
            throw MultistoreEnabledException::create();
        }

        $model = $this->models->find($command->modelId) ?? throw ModelNotFoundException::forModel($command->modelId);

        if (!$model->active) {
            throw InactiveModelException::forModel($command->modelId);
        }

        $acceptsCombinations = $this->products->acceptsCombinations($command->productId)
            ?? throw ProductNotFoundException::forProduct($command->productId);

        if (!$acceptsCombinations) {
            throw ProductWithoutCombinationsException::forProduct($command->productId);
        }

        // Tells the user early. A model can still use the product later: the calculation reports it too.
        $modelNames = $this->modelReader->modelsUsing($command->productId);

        if ([] !== $modelNames) {
            throw new ProductIsComponentException($command->productId, $modelNames);
        }

        $this->kits->add(Kit::adopt($command->productId, $command->modelId, []));
    }
}
