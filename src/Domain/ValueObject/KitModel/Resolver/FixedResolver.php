<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;

final class FixedResolver implements Resolver
{
    public function __construct(public readonly ComponentTarget $target)
    {
    }

    public function resolve(OptionSet $optionSet): ComponentTarget
    {
        return $this->target;
    }

    public function targets(): array
    {
        return [$this->target];
    }
}
