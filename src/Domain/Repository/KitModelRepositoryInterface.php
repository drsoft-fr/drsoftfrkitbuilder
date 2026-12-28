<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Repository;

use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;

interface KitModelRepositoryInterface
{
    public function find(int $id): ?KitModel;

    /**
     * Creates the model, or replaces the version that was read, and records a revision.
     *
     * @param int|null $employeeId Author of the revision
     *
     * @return KitModel With its new identity, revision and lock version
     *
     * @throws ModelChangedException When the model is no longer the one that was read
     */
    public function save(KitModel $model, ?int $employeeId): KitModel;
}
