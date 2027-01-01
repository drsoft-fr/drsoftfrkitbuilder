<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Service;

use Closure;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\Condition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\ConditionTest;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Line;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\FixedAttribute;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\MappedOption;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\MappingRule;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ModelSettings;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Option;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionValue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\ComponentTarget;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\FixedResolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\PlaceholderResolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\Resolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\TableCell;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\TableResolver;
use LogicException;

/**
 * The only place that knows where a model holds IDs of the shop. Each one is given to a function, which
 * answers with the ID to write instead. The export uses it to list these IDs, the import to change them.
 */
final class ModelIdTranslator
{
    /**
     * Disabled lines included: they can be enabled later.
     *
     * @param Closure(int): int $group
     * @param Closure(int, int): int $attribute Attribute group ID, attribute ID
     * @param Closure(int): int $product
     * @param Closure(int, int): int $combination Product ID, combination ID
     */
    public function translate(KitModel $model, Closure $group, Closure $attribute, Closure $product, Closure $combination): KitModel
    {
        $target = static fn (ComponentTarget $target): ComponentTarget => new ComponentTarget(
            $product($target->productId),
            null === $target->combinationId ? null : $combination($target->productId, $target->combinationId)
        );
        $condition = static fn (Condition $condition): Condition => new Condition(array_map(
            static fn (array $tests): array => array_map(static fn (ConditionTest $test): ConditionTest => new ConditionTest(
                $group($test->attributeGroupId),
                $test->operator,
                array_map(static fn (int $id): int => $attribute($test->attributeGroupId, $id), $test->attributeIds)
            ), $tests),
            $condition->groups
        ));
        $settings = $model->settings;

        return new KitModel(
            $model->name,
            array_map(static fn (Option $option): Option => new Option(
                $group($option->attributeGroupId),
                array_map(static fn (OptionValue $value): OptionValue => new OptionValue(
                    $attribute($option->attributeGroupId, $value->attributeId),
                    $value->code
                ), $option->values),
                null === $option->defaultAttributeId ? null : $attribute($option->attributeGroupId, $option->defaultAttributeId)
            ), $model->options),
            $model->parameters,
            array_map(fn (Line $line): Line => new Line(
                $line->code,
                $line->label,
                $this->resolver($line->resolver, $group, $attribute, $target),
                $line->quantityFormula,
                null === $line->condition ? null : $condition($line->condition),
                array_map(fn (MappingRule $rule): MappingRule => $this->mapping($rule, $group, $attribute), $line->mapping),
                $line->active
            ), $model->lines),
            array_map($condition, $model->exclusions),
            new ModelSettings(
                $settings->referencePattern->withOptionIds($group),
                $settings->priceRounding,
                $settings->untrackedStockQuantity,
                $settings->updateDimensions,
                $settings->resyncByCron,
                $settings->showOnDeliverySlip
            ),
            $model->description,
            $model->active
        );
    }

    private function resolver(Resolver $resolver, Closure $group, Closure $attribute, Closure $target): Resolver
    {
        return match (true) {
            $resolver instanceof FixedResolver => new FixedResolver($target($resolver->target)),
            $resolver instanceof TableResolver => new TableResolver(
                array_map($group, $resolver->attributeGroupIds),
                array_map(static function (TableCell $cell) use ($group, $attribute, $target): TableCell {
                    $ids = [];

                    foreach ($cell->attributeIds as $groupId => $attributeId) {
                        $ids[$group($groupId)] = $attribute($groupId, $attributeId);
                    }

                    return new TableCell($ids, $target($cell->target));
                }, $resolver->cells)
            ),
            $resolver instanceof PlaceholderResolver => $resolver,
            default => throw new LogicException(sprintf('Unknown IDs in %s.', $resolver::class)),
        };
    }

    private function mapping(MappingRule $rule, Closure $group, Closure $attribute): MappingRule
    {
        $componentGroupId = $rule->componentGroupId();

        if ($rule instanceof FixedAttribute) {
            return new FixedAttribute($group($componentGroupId), $attribute($componentGroupId, $rule->attributeId));
        }

        if (!$rule instanceof MappedOption) {
            throw new LogicException(sprintf('Unknown IDs in %s.', $rule::class));
        }

        $ids = [];

        foreach ($rule->attributeIds as $kitAttributeId => $componentAttributeId) {
            $ids[$attribute($rule->optionGroupId, $kitAttributeId)] = $attribute($componentGroupId, $componentAttributeId);
        }

        return new MappedOption($group($componentGroupId), $group($rule->optionGroupId), $ids);
    }
}
