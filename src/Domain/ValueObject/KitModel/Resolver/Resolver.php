<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;

/**
 * Says which product a line uses for an option set (specification §5.3).
 */
interface Resolver
{
    /**
     * @return ComponentTarget|null Null when no product is given for this option set
     */
    public function resolve(OptionSet $optionSet): ?ComponentTarget;

    /**
     * @return ComponentTarget[] Every product the line can use
     */
    public function targets(): array;
}
