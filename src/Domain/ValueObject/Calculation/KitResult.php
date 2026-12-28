<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Calculation;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\Dimensions;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;

/**
 * Every combination of a kit, computed. This is what the preview shows and a publish writes.
 */
final class KitResult
{
    /**
     * @param CombinationResult[] $combinations Empty when the model is not valid
     * @param Issue[] $issues Problems of the model or of the kit, not of one combination
     * @param Dimensions|null $dimensions To write on the kit product; null: leave them as they are
     */
    public function __construct(
        public readonly array $combinations,
        public readonly array $issues,
        public readonly ?Dimensions $dimensions = null
    ) {
    }

    /**
     * A kit with an error cannot be published (specification §7.2).
     */
    public function hasError(): bool
    {
        if (Issue::hasError($this->issues)) {
            return true;
        }

        foreach ($this->combinations as $combination) {
            if ($combination->hasError()) {
                return true;
            }
        }

        return false;
    }
}
