<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Exception\Model;

use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;

/**
 * The rules of the model contain errors: nothing was saved.
 */
final class InvalidModelException extends ApplicationException
{
    /**
     * @param Issue[] $issues
     */
    public function __construct(public readonly array $issues, public readonly KitModel $model)
    {
        parent::__construct(sprintf('The model has %d problem(s).', count($issues)));
    }
}
