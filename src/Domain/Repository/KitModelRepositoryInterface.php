<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Repository;

use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\DamagedModelException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelInUseException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\DeletedModel;

interface KitModelRepositoryInterface
{
    /**
     * @throws DamagedModelException
     */
    public function find(int $id): ?KitModel;

    /**
     * Creates the model, or replaces the version that was read, and records a revision.
     * When the model is already stored as it is, nothing is written: a save sent again after a lost
     * answer succeeds.
     *
     * @param int|null $employeeId Author of the revision
     * @param string|null $creationKey Names one creation, for a model without ID: sent again with the
     *                                 same key, it saves the model already created, not a second one
     *
     * @return KitModel With its new identity, revision and lock version
     *
     * @throws ModelChangedException When the model is no longer the one that was read
     * @throws ModelBusyException When another save got in the way
     */
    public function save(KitModel $model, ?int $employeeId, ?string $creationKey = null): KitModel;

    /**
     * Deletes the model with its revisions, even when its stored data is damaged.
     *
     * @throws ModelNotFoundException
     * @throws ModelInUseException While kits use it
     * @throws ModelBusyException When another save got in the way
     */
    public function delete(int $id): DeletedModel;
}
