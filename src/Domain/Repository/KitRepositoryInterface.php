<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Repository;

use DrSoftFr\Module\KitBuilder\Domain\Entity\Kit;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\DamagedKitException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\ProductAlreadyKitException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;

/**
 * A kit is known by its product: a product has one kit at most.
 */
interface KitRepositoryInterface
{
    /**
     * @throws DamagedKitException
     */
    public function find(int $productId): ?Kit;

    /**
     * @throws ProductAlreadyKitException
     * @throws ModelNotFoundException When the model was deleted in the meantime
     * @throws KitBusyException
     */
    public function add(Kit $kit): void;

    /**
     * Replaces the version that was read, and adds 1 to its lock version.
     *
     * @throws KitChangedException When the kit is no longer the one that was read
     * @throws KitBusyException
     */
    public function save(Kit $kit): void;

    /**
     * Deletes the kit, even when its stored data is damaged. The product and its combinations stay.
     *
     * @throws KitNotFoundException
     * @throws KitBusyException
     */
    public function remove(int $productId): void;
}
