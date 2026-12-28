<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Calculation;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Composition\Composition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;

/**
 * One kit combination, computed. Without totals when it has an error.
 */
final class CombinationResult
{
    /**
     * @param Issue[] $issues
     */
    public function __construct(
        public readonly OptionSet $optionSet,
        public readonly Composition $composition,
        public readonly ?CombinationTotals $totals,
        public readonly array $issues
    ) {
    }

    public function withIssue(Issue $issue): self
    {
        return new self($this->optionSet, $this->composition, $this->totals, [...$this->issues, $issue]);
    }

    public function hasError(): bool
    {
        return Issue::hasError($this->issues);
    }
}
