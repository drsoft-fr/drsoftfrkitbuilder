<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Service;

use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;

/**
 * Cartesian product of the option values, minus the exclusions (specification §5.1).
 */
final class OptionSetGenerator
{
    /**
     * Guard against a model that would exhaust the memory, before exclusions. Creating that many
     * combinations already takes about ten minutes (phase 0 note §5).
     */
    public const MAX_OPTION_SETS = 5000;

    /**
     * Number of option sets before exclusions, or null above the limit.
     */
    public function count(KitModel $model): ?int
    {
        $count = 1;

        foreach ($model->options as $option) {
            $count *= count($option->values);

            if ($count > self::MAX_OPTION_SETS) {
                return null;
            }
        }

        return $count;
    }

    /**
     * @param KitModel $model A model within the limit, with at least one option
     *
     * @return OptionSet[] The last option varies first
     */
    public function generate(KitModel $model): array
    {
        $sets = [[]];

        foreach ($model->options as $option) {
            $next = [];

            foreach ($sets as $attributeIds) {
                foreach ($option->values as $value) {
                    $next[] = $attributeIds + [$option->attributeGroupId => $value->attributeId];
                }
            }

            $sets = $next;
        }

        $optionSets = [];

        foreach ($sets as $attributeIds) {
            $optionSet = new OptionSet($attributeIds);

            foreach ($model->exclusions as $exclusion) {
                if ($exclusion->matches($optionSet)) {
                    continue 2;
                }
            }

            $optionSets[] = $optionSet;
        }

        return $optionSets;
    }
}
