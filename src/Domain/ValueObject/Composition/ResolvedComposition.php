<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Composition;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;

final class ResolvedComposition
{
    /**
     * @param Composition $composition Incomplete when there is an error
     * @param Issue[] $issues
     */
    public function __construct(
        public readonly Composition $composition,
        public readonly array $issues
    ) {
    }
}
