<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;

/**
 * Line written before its products exist (type "None" of the specification).
 */
final class PlaceholderResolver implements Resolver
{
    public function resolve(OptionSet $optionSet): ?ComponentTarget
    {
        return null;
    }

    public function targets(): array
    {
        return [];
    }
}
