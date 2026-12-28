<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Service;

use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Formula\FormulaException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\CircularReferenceException;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Formula;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Parser;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\IssueCode;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\Condition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Line;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\MappedOption;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ModelSettings;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Option;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Parameter;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\TableResolver;

/**
 * Checks the structure of a model, without looking at any product (specification §9.2).
 *
 * Codes are compared without case, like the unique keys of the database. The rules of a disabled
 * line are not checked: it can be saved unfinished.
 */
final class ModelValidator
{
    private const VALUE_CODE = '/^[A-Za-z0-9_.-]{1,32}$/D';
    private const MAX_LABEL_LENGTH = 255;
    private const MAX_UNIT_LENGTH = 32;
    private const MAX_DESCRIPTION_LENGTH = 5000;
    private const NAME_CODE = '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D';

    /**
     * @var Issue[]
     */
    private array $issues = [];

    public function __construct(private readonly OptionSetGenerator $generator = new OptionSetGenerator())
    {
    }

    /**
     * @return Issue[] All the problems found, not only the first one
     */
    public function validate(KitModel $model): array
    {
        $this->issues = [];

        $this->checkTexts($model);
        $this->checkNumbers($model);
        $this->checkOptions($model);
        $this->checkParameters($model);
        $this->checkLines($model);

        foreach (array_values($model->exclusions) as $index => $exclusion) {
            $this->checkCondition($model, $exclusion, ['exclusion' => $index + 1]);
        }

        $this->checkReferencePattern($model);

        // Needs options and exclusions that can be computed.
        if ([] === $this->issues && [] === $this->generator->generate($model)) {
            $this->error(IssueCode::EverythingExcluded, 'The exclusions leave no combination to sell');
        }

        return $this->issues;
    }

    /**
     * Sizes of the columns: MySQL would refuse the text, or cut it without an error.
     */
    private function checkTexts(KitModel $model): void
    {
        if ('' === trim($model->name)) {
            $this->error(IssueCode::MissingName, 'The model has no name');
        }

        $this->checkLength($model->name, self::MAX_LABEL_LENGTH, ['field' => 'name']);
        $this->checkLength($model->description, self::MAX_DESCRIPTION_LENGTH, ['field' => 'description']);

        foreach ($model->parameters as $parameter) {
            $context = ['parameter' => $parameter->code];
            $this->checkLength($parameter->label, self::MAX_LABEL_LENGTH, $context + ['field' => 'label']);
            $this->checkLength((string) $parameter->unit, self::MAX_UNIT_LENGTH, $context + ['field' => 'unit']);
        }

        foreach ($model->lines as $line) {
            $context = ['line' => $line->code];
            $this->checkLength($line->label, self::MAX_LABEL_LENGTH, $context + ['field' => 'label']);

            // The formula of an active line is parsed, which checks its length too.
            if (!$line->active) {
                $this->checkLength($line->quantityFormula, Formula::MAX_LENGTH, $context + ['field' => 'quantity_formula']);
            }
        }
    }

    /**
     * @param array<string, string|int> $context
     */
    private function checkLength(string $text, int $max, array $context): void
    {
        if (mb_strlen($text, 'UTF-8') > $max) {
            $this->error(IssueCode::TextTooLong, sprintf('The text is longer than %d characters', $max), $context + ['max' => $max]);
        }
    }

    /**
     * Numbers are stored with 6 decimals: a finer one would change when the model is saved.
     */
    private function checkNumbers(KitModel $model): void
    {
        $message = 'The number has more than 6 decimals or is too large';

        foreach ($model->parameters as $parameter) {
            if (!$parameter->defaultValue->fitsDatabase()) {
                $this->error(IssueCode::InvalidNumber, $message, ['parameter' => $parameter->code]);
            }
        }

        $step = $model->settings->priceRounding->step;

        if (null !== $step && !$step->fitsDatabase()) {
            $this->error(IssueCode::InvalidNumber, $message, ['field' => 'price_rounding']);
        }

        if ($model->settings->untrackedStockQuantity > ModelSettings::MAX_STOCK_QUANTITY) {
            $this->error(
                IssueCode::InvalidNumber,
                sprintf('The quantity is larger than %d', ModelSettings::MAX_STOCK_QUANTITY),
                ['field' => 'untracked_stock_quantity', 'max' => ModelSettings::MAX_STOCK_QUANTITY]
            );
        }
    }

    private function checkOptions(KitModel $model): void
    {
        if ([] === $model->options) {
            $this->error(IssueCode::NoOption, 'The model has no option');
        }

        $groups = [];

        foreach ($model->options as $option) {
            $context = ['option' => $option->attributeGroupId];

            if (isset($groups[$option->attributeGroupId])) {
                $this->error(IssueCode::DuplicateOption, 'The same attribute group is used twice', $context);
            }

            $groups[$option->attributeGroupId] = true;

            if ([] === $option->values) {
                $this->error(IssueCode::OptionWithoutValue, 'The option has no value', $context);

                continue;
            }

            $attributes = [];
            $codes = [];

            foreach ($option->values as $value) {
                $valueContext = $context + ['attribute' => $value->attributeId];

                if (isset($attributes[$value->attributeId])) {
                    $this->error(IssueCode::DuplicateOptionValue, 'The same value is used twice', $valueContext);
                }

                $attributes[$value->attributeId] = true;
                $this->checkCode($value->code, self::VALUE_CODE, $codes, $valueContext);
            }

            if (null === $option->defaultAttributeId || !isset($attributes[$option->defaultAttributeId])) {
                $this->error(IssueCode::InvalidDefaultValue, 'The option needs one of its values as default', $context);
            }
        }

        if (null === $this->generator->count($model)) {
            $this->error(
                IssueCode::TooManyOptionSets,
                sprintf('The options give more than %d combinations', OptionSetGenerator::MAX_OPTION_SETS),
                ['max' => OptionSetGenerator::MAX_OPTION_SETS]
            );
        }
    }

    private function checkParameters(KitModel $model): void
    {
        $codes = [];

        foreach ($model->parameters as $parameter) {
            $context = ['parameter' => $parameter->code];
            $this->checkCode($parameter->code, self::NAME_CODE, $codes, $context);

            if (in_array($parameter->code, Parser::reservedNames(), true)) {
                $this->error(IssueCode::ReservedCode, sprintf('"%s" is the name of a function', $parameter->code), $context);
            }
        }
    }

    private function checkLines(KitModel $model): void
    {
        if ([] === $model->activeLines()) {
            $this->error(IssueCode::NoLine, 'The model has no active line');
        }

        $codes = [];
        $active = [];

        foreach ($model->lines as $line) {
            $this->checkCode($line->code, self::NAME_CODE, $codes, ['line' => $line->code]);
            $active[$line->code] = $line->active;
        }

        $parameters = [];

        foreach ($model->parameters as $parameter) {
            $parameters[$parameter->code] = true;
        }

        $references = [];

        foreach ($model->activeLines() as $line) {
            $references[$line->code] = $this->checkFormula($line, $parameters, $active);

            if (null !== $line->condition) {
                $this->checkCondition($model, $line->condition, ['line' => $line->code]);
            }

            if ($line->resolver instanceof TableResolver) {
                $this->checkTable($model, $line->resolver, $line->code);
            }

            $this->checkMapping($model, $line);
        }

        try {
            (new LineSorter())->sort($references);
        } catch (CircularReferenceException $e) {
            $this->error(IssueCode::CircularReference, $e->getMessage(), [
                'line' => $e->path[0],
                'path' => implode(' > ', $e->path),
            ]);
        }
    }

    /**
     * @param array<string, true> $parameters Known parameter codes
     * @param array<string, bool> $lines Line code => active
     *
     * @return string[] Active lines read by the formula
     */
    private function checkFormula(Line $line, array $parameters, array $lines): array
    {
        try {
            $formula = Formula::parse($line->quantityFormula);
        } catch (FormulaException $e) {
            $this->issues[] = Issue::fromFormula($e, $line->code);

            return [];
        }

        foreach ($formula->parameterPositions as $code => $position) {
            if (!isset($parameters[$code])) {
                $this->issues[] = Issue::fromFormula(FormulaException::unknownParameter($code, $position), $line->code);
            }
        }

        $references = [];

        foreach ($formula->linePositions as $code => $position) {
            if (!isset($lines[$code])) {
                $this->issues[] = Issue::fromFormula(FormulaException::unknownLine($code, $position), $line->code);
            } elseif (!$lines[$code]) {
                // Counting it as 0 would silently publish wrong quantities.
                $this->error(
                    IssueCode::DisabledLineReferenced,
                    sprintf('The formula reads the disabled line "%s"', $code),
                    ['line' => $line->code, 'referenced_line' => $code, 'position' => $position]
                );
            } else {
                $references[] = $code;
            }
        }

        return $references;
    }

    /**
     * @param array<string, string|int> $context
     */
    private function checkCondition(KitModel $model, Condition $condition, array $context): void
    {
        if ([] === $condition->groups || in_array([], $condition->groups, true)) {
            $this->error(IssueCode::EmptyCondition, 'The condition has no test', $context);
        }

        foreach ($condition->groups as $tests) {
            foreach ($tests as $test) {
                foreach ($test->attributeIds as $attributeId) {
                    $this->checkOptionValue($model, $test->attributeGroupId, $attributeId, $context);
                }
            }
        }
    }

    private function checkTable(KitModel $model, TableResolver $table, string $lineCode): void
    {
        $context = ['line' => $lineCode];

        if ([] === $table->attributeGroupIds || [] === $table->cells) {
            $this->error(IssueCode::EmptyTable, 'The component table is empty', $context);

            return;
        }

        foreach ($table->attributeGroupIds as $groupId) {
            if (null === $model->option($groupId)) {
                $this->error(IssueCode::UnknownOption, 'The model has no option on this attribute group', $context + ['option' => $groupId]);

                return;
            }
        }

        $keys = [];

        foreach ($table->cells as $cell) {
            $key = $table->key($cell->attributeIds);
            $cellContext = $context + ['cell' => $key];

            if (
                count($cell->attributeIds) !== count($table->attributeGroupIds)
                || [] !== array_diff($table->attributeGroupIds, array_keys($cell->attributeIds))
            ) {
                $this->error(IssueCode::InvalidTableCell, 'A table cell does not match the options of the table', $cellContext);

                continue;
            }

            foreach ($cell->attributeIds as $groupId => $attributeId) {
                $this->checkOptionValue($model, $groupId, $attributeId, $cellContext);
            }

            if (isset($keys[$key])) {
                $this->error(IssueCode::DuplicateTableCell, 'The same table cell is given twice', $cellContext);
            }

            $keys[$key] = true;
        }
    }

    private function checkMapping(KitModel $model, Line $line): void
    {
        $groups = [];

        foreach ($line->mapping as $rule) {
            $context = ['line' => $line->code, 'component_group' => $rule->componentGroupId()];

            if (isset($groups[$rule->componentGroupId()])) {
                $this->error(IssueCode::DuplicateMapping, 'Two mapping rules give the same component attribute', $context);
            }

            $groups[$rule->componentGroupId()] = true;

            if (!$rule instanceof MappedOption) {
                continue;
            }

            if (null === $model->option($rule->optionGroupId)) {
                $this->error(IssueCode::UnknownOption, 'The model has no option on this attribute group', $context + ['option' => $rule->optionGroupId]);

                continue;
            }

            foreach (array_keys($rule->attributeIds) as $attributeId) {
                $this->checkOptionValue($model, $rule->optionGroupId, $attributeId, $context);
            }
        }
    }

    private function checkReferencePattern(KitModel $model): void
    {
        $pattern = $model->settings->referencePattern;
        $unknown = $pattern->unknownTokens(
            array_map(static fn (Option $option): int => $option->attributeGroupId, $model->options),
            array_map(static fn (Parameter $parameter): string => $parameter->code, $model->parameters)
        );

        foreach ($unknown as $token) {
            $this->error(IssueCode::UnknownReferenceToken, sprintf('Unknown token {%s} in the reference pattern', $token), ['token' => $token]);
        }

        if ($pattern->hasForbiddenCharacter()) {
            $this->error(IssueCode::InvalidReferencePattern, 'A reference cannot contain < > ; = { }');
        }
    }

    /**
     * @param array<string, string|int> $context
     */
    private function checkOptionValue(KitModel $model, int $groupId, int $attributeId, array $context): void
    {
        $option = $model->option($groupId);

        if (null === $option) {
            $this->error(IssueCode::UnknownOption, 'The model has no option on this attribute group', $context + ['option' => $groupId]);
        } elseif (null === $option->value($attributeId)) {
            $this->error(IssueCode::UnknownOptionValue, 'The option does not use this value', $context + ['option' => $groupId, 'attribute' => $attributeId]);
        }
    }

    /**
     * @param array<string, true> $known Codes already seen, completed by this method
     * @param array<string, string|int> $context
     */
    private function checkCode(string $code, string $pattern, array &$known, array $context): void
    {
        $context['code'] = $code;

        if (1 !== preg_match($pattern, $code)) {
            $this->error(IssueCode::InvalidCode, sprintf('"%s" is not a valid code', $code), $context);

            return;
        }

        $key = strtolower($code);

        if (isset($known[$key])) {
            $this->error(IssueCode::DuplicateCode, sprintf('The code "%s" is used twice', $code), $context);
        }

        $known[$key] = true;
    }

    /**
     * @param array<string, string|int> $context
     */
    private function error(IssueCode $code, string $message, array $context = []): void
    {
        $this->issues[] = Issue::error($code, $message, $context);
    }
}
