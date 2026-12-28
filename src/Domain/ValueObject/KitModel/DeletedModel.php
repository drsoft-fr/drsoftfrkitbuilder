<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel;

/**
 * What is worth keeping of a deleted model, for the log: its revisions are deleted with it.
 */
final class DeletedModel
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly int $revision
    ) {
    }
}
