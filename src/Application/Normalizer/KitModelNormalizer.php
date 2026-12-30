<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Normalizer;

use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelDataException;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelConstraintException;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\Condition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\ConditionTest;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\TestOperator;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Line;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\FixedAttribute;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\MappedOption;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\MappingRule;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ModelSettings;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Option;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionValue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Parameter;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\PriceRounding;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ReferencePattern;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\ComponentTarget;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\FixedResolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\PlaceholderResolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\Resolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\TableCell;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\TableResolver;
use LogicException;
use stdClass;

/**
 * The only JSON form of a kit model: editor, database columns, revisions and export share it.
 * The identity (ID, revision, lock version) is not part of it.
 */
final class KitModelNormalizer
{
    /**
     * @return array<string, mixed>
     */
    public function normalize(KitModel $model): array
    {
        $settings = $model->settings;

        return [
            'name' => $model->name,
            'description' => $model->description,
            'active' => $model->active,
            'options' => array_map(static fn (Option $option): array => [
                'attributeGroupId' => $option->attributeGroupId,
                'defaultAttributeId' => $option->defaultAttributeId,
                'values' => array_map(static fn (OptionValue $value): array => [
                    'attributeId' => $value->attributeId,
                    'code' => $value->code,
                ], array_values($option->values)),
            ], array_values($model->options)),
            'parameters' => array_map(static fn (Parameter $parameter): array => [
                'code' => $parameter->code,
                'label' => $parameter->label,
                'unit' => $parameter->unit,
                'defaultValue' => $parameter->defaultValue->toString(),
            ], array_values($model->parameters)),
            'lines' => array_map(fn (Line $line): array => [
                'code' => $line->code,
                'label' => $line->label,
                'active' => $line->active,
                'resolver' => $this->normalizeResolver($line->resolver),
                'quantityFormula' => $line->quantityFormula,
                'condition' => null === $line->condition ? null : $this->normalizeCondition($line->condition),
                'mapping' => array_map([$this, 'normalizeMapping'], $this->sortedRules($line->mapping)),
            ], array_values($model->lines)),
            'exclusions' => array_map([$this, 'normalizeCondition'], array_values($model->exclusions)),
            'settings' => [
                'referencePattern' => $settings->referencePattern->pattern,
                'priceRoundingStep' => $settings->priceRounding->step?->toString(),
                'untrackedStockQuantity' => $settings->untrackedStockQuantity,
                'updateDimensions' => $settings->updateDimensions,
                'resyncByCron' => $settings->resyncByCron,
                'showOnDeliverySlip' => $settings->showOnDeliverySlip,
            ],
        ];
    }

    /**
     * Checks the structure only: ModelValidator checks the rules.
     *
     * @throws InvalidModelDataException
     */
    public function denormalize(mixed $data, ?int $id = null, int $revision = 0, int $lockVersion = 0): KitModel
    {
        return DataReader::read($data, fn (DataReader $model): KitModel => $this->read($model, $id, $revision, $lockVersion));
    }

    /**
     * Same as denormalize(), for a model inside a larger object.
     *
     * @throws InvalidModelDataException
     */
    public function read(DataReader $model, ?int $id = null, int $revision = 0, int $lockVersion = 0): KitModel
    {
        return new KitModel(
            $model->string('name'),
            $model->objects('options', $this->option(...)),
            $model->objects('parameters', $this->parameter(...)),
            $model->objects('lines', $this->line(...)),
            $model->objects('exclusions', $this->condition(...)),
            $model->object('settings', $this->settings(...)),
            $model->string('description'),
            $model->bool('active'),
            $id,
            $revision,
            $lockVersion
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeResolver(Resolver $resolver): array
    {
        return match (true) {
            $resolver instanceof FixedResolver => ['type' => 'fixed'] + $this->normalizeTarget($resolver->target),
            $resolver instanceof TableResolver => [
                'type' => 'table',
                'attributeGroupIds' => array_values($resolver->attributeGroupIds),
                'cells' => array_map(
                    fn (TableCell $cell): array => ['attributeIds' => $this->normalizeMap($cell->attributeIds)] + $this->normalizeTarget($cell->target),
                    $this->sortedCells($resolver)
                ),
            ],
            $resolver instanceof PlaceholderResolver => ['type' => 'none'],
            default => throw new LogicException(sprintf('No JSON form for %s.', $resolver::class)),
        };
    }

    /**
     * The order of the cells means nothing: the same table must keep the same JSON.
     *
     * @return array<int, TableCell>
     */
    private function sortedCells(TableResolver $table): array
    {
        $cells = array_values($table->cells);
        $keys = array_map(static fn (TableCell $cell): string => $table->key($cell->attributeIds), $cells);
        asort($keys, SORT_NATURAL);

        return array_map(static fn (int $index): TableCell => $cells[$index], array_keys($keys));
    }

    /**
     * @return array<string, int|null>
     */
    private function normalizeTarget(ComponentTarget $target): array
    {
        return ['productId' => $target->productId, 'combinationId' => $target->combinationId];
    }

    /**
     * An empty PHP array would become the JSON list [], and the editor could not add keys to it.
     * Sorted, because JavaScript sorts these keys: an unchanged model must keep the same JSON.
     *
     * @param array<int, int> $map
     *
     * @return array<int, int>|stdClass
     */
    private function normalizeMap(array $map): array|stdClass
    {
        ksort($map);

        return [] === $map ? new stdClass() : $map;
    }

    /**
     * Like the cells of a table: the order of the rules means nothing.
     *
     * @param MappingRule[] $rules
     *
     * @return MappingRule[]
     */
    private function sortedRules(array $rules): array
    {
        usort($rules, static fn (MappingRule $a, MappingRule $b): int => $a->componentGroupId() <=> $b->componentGroupId());

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeMapping(MappingRule $rule): array
    {
        $data = ['componentGroupId' => $rule->componentGroupId()];

        return match (true) {
            $rule instanceof FixedAttribute => $data + ['type' => 'fixed', 'attributeId' => $rule->attributeId],
            $rule instanceof MappedOption => $data + [
                'type' => 'option',
                'optionGroupId' => $rule->optionGroupId,
                'attributeIds' => $this->normalizeMap($rule->attributeIds),
            ],
            default => throw new LogicException(sprintf('No JSON form for %s.', $rule::class)),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeCondition(Condition $condition): array
    {
        return ['groups' => array_map(static fn (array $tests): array => array_map(
            static fn (ConditionTest $test): array => [
                'attributeGroupId' => $test->attributeGroupId,
                'operator' => $test->operator->value,
                'attributeIds' => array_values($test->attributeIds),
            ],
            array_values($tests)
        ), array_values($condition->groups))];
    }

    private function option(DataReader $option): Option
    {
        return new Option(
            $option->id('attributeGroupId'),
            $option->objects(
                'values',
                static fn (DataReader $value): OptionValue => new OptionValue($value->id('attributeId'), $value->string('code'))
            ),
            $option->nullableId('defaultAttributeId')
        );
    }

    private function parameter(DataReader $parameter): Parameter
    {
        return new Parameter(
            $parameter->string('code'),
            $parameter->string('label'),
            $parameter->number('defaultValue'),
            $parameter->nullableString('unit')
        );
    }

    private function line(DataReader $line): Line
    {
        return new Line(
            $line->string('code'),
            $line->string('label'),
            $line->object('resolver', $this->resolver(...)),
            $line->string('quantityFormula'),
            $line->isNull('condition') ? null : $line->object('condition', $this->condition(...)),
            $line->objects('mapping', $this->mapping(...)),
            $line->bool('active')
        );
    }

    private function resolver(DataReader $resolver): Resolver
    {
        return match ($resolver->string('type')) {
            'fixed' => new FixedResolver($this->target($resolver)),
            'table' => new TableResolver(
                $resolver->ids('attributeGroupIds'),
                $resolver->objects(
                    'cells',
                    fn (DataReader $cell): TableCell => new TableCell($cell->idMap('attributeIds'), $this->target($cell))
                )
            ),
            'none' => new PlaceholderResolver(),
            default => throw $resolver->error('type', 'unknown type'),
        };
    }

    private function target(DataReader $target): ComponentTarget
    {
        return new ComponentTarget($target->id('productId'), $target->nullableId('combinationId'));
    }

    private function mapping(DataReader $rule): MappingRule
    {
        return match ($rule->string('type')) {
            'fixed' => new FixedAttribute($rule->id('componentGroupId'), $rule->id('attributeId')),
            'option' => new MappedOption($rule->id('componentGroupId'), $rule->id('optionGroupId'), $rule->idMap('attributeIds')),
            default => throw $rule->error('type', 'unknown type'),
        };
    }

    private function condition(DataReader $condition): Condition
    {
        return new Condition($condition->objectLists('groups', $this->conditionTest(...)));
    }

    private function conditionTest(DataReader $test): ConditionTest
    {
        $operator = TestOperator::tryFrom($test->string('operator')) ?? throw $test->error('operator', 'unknown operator');

        try {
            return new ConditionTest($test->id('attributeGroupId'), $operator, $test->ids('attributeIds'));
        } catch (ModelConstraintException $e) {
            throw new InvalidModelDataException($test->path, $e->getMessage(), $e);
        }
    }

    private function settings(DataReader $settings): ModelSettings
    {
        $step = $settings->nullableNumber('priceRoundingStep');

        try {
            return new ModelSettings(
                new ReferencePattern($settings->string('referencePattern')),
                null === $step ? PriceRounding::none() : PriceRounding::toStep($step),
                $settings->int('untrackedStockQuantity'),
                $settings->bool('updateDimensions'),
                $settings->bool('resyncByCron'),
                $settings->bool('showOnDeliverySlip')
            );
        } catch (ModelConstraintException $e) {
            throw new InvalidModelDataException($settings->path, $e->getMessage(), $e);
        }
    }
}
