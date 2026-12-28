<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;

/**
 * Groups of tests: matches when all the tests of at least one group pass (specification §5.6).
 */
final class Condition
{
    /**
     * @param array<int, ConditionTest[]> $groups
     */
    public function __construct(public readonly array $groups)
    {
    }

    public function matches(OptionSet $optionSet): bool
    {
        foreach ($this->groups as $tests) {
            foreach ($tests as $test) {
                if (!$test->matches($optionSet)) {
                    continue 2;
                }
            }

            return true;
        }

        return false;
    }
}
