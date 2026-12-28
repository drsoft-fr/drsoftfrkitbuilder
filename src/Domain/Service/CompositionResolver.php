<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Service;

use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Formula\FormulaException;
use DrSoftFr\Module\KitBuilder\Domain\Formula\EvaluationContext;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Formula;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\ComponentCatalog;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\ComponentCombination;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\ComponentProduct;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Composition\Composition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Composition\CompositionItem;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Composition\ResolvedComposition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\IssueCode;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Line;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\PlaceholderResolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Turns the lines of a valid model into the components of one option set (specification §5.3 to
 * §5.6). Formulas are parsed once for all the option sets of a kit.
 */
final class CompositionResolver
{
    /**
     * @var array<string, Line> Active lines, in display order
     */
    private array $lines = [];

    /**
     * @var array<string, Formula>
     */
    private array $formulas = [];

    /**
     * @var string[] Line codes, each one after the lines it reads
     */
    private array $evaluationOrder;

    /**
     * @param KitModel $model A model ModelValidator accepts
     * @param array<string, Rational> $parameters Value of every parameter of the model
     */
    public function __construct(
        KitModel $model,
        private readonly array $parameters,
        private readonly ComponentCatalog $catalog
    ) {
        $references = [];

        foreach ($model->activeLines() as $line) {
            $formula = Formula::parse($line->quantityFormula);
            $this->lines[$line->code] = $line;
            $this->formulas[$line->code] = $formula;
            $references[$line->code] = array_keys($formula->linePositions);
        }

        $this->evaluationOrder = (new LineSorter())->sort($references);
    }

    public function resolve(OptionSet $optionSet): ResolvedComposition
    {
        $issues = [];
        $quantities = $this->quantities($optionSet, $issues);
        $components = [];

        foreach ($this->lines as $code => $line) {
            if (0 === ($quantities[$code] ?? 0)) {
                continue;
            }

            if ($line->resolver instanceof PlaceholderResolver) {
                // The kit would be sold without this component, and too cheap.
                $issues[] = Issue::error(
                    IssueCode::PlaceholderLine,
                    sprintf('The line "%s" has no component yet', $code),
                    ['line' => $code]
                );

                continue;
            }

            $component = $this->component($line, $quantities[$code], $optionSet, $issues);

            if (null !== $component) {
                $components[] = $component;
            }
        }

        $composition = new Composition($components);

        // Each line is within the limit, but several lines can ask for the same component.
        foreach ($composition->components as $component) {
            if ($component->quantity > CompositionItem::MAX_QUANTITY) {
                $issues[] = $this->quantityTooLarge([
                    'line' => $component->lineCodes[0],
                    'product' => $component->product->id,
                    'quantity' => $component->quantity,
                ]);
            }
        }

        return new ResolvedComposition($composition, $issues);
    }

    /**
     * A line whose condition does not match counts for 0 in the other formulas. A line in error, and
     * the lines that read it, have no quantity: only the first error is reported.
     *
     * @param Issue[] $issues
     *
     * @return array<string, int>
     */
    private function quantities(OptionSet $optionSet, array &$issues): array
    {
        $quantities = [];

        foreach ($this->evaluationOrder as $code) {
            $condition = $this->lines[$code]->condition;

            if (null !== $condition && !$condition->matches($optionSet)) {
                $quantities[$code] = 0;

                continue;
            }

            foreach (array_keys($this->formulas[$code]->linePositions) as $reference) {
                if (!isset($quantities[$reference])) {
                    continue 2;
                }
            }

            try {
                $quantity = $this->formulas[$code]->evaluate(new EvaluationContext($this->parameters, $quantities));
            } catch (FormulaException $e) {
                $issues[] = Issue::fromFormula($e, $code);

                continue;
            }

            $context = ['line' => $code, 'quantity' => $quantity->toString()];

            if ($quantity->sign() < 0) {
                $issues[] = Issue::error(IssueCode::QuantityNegative, 'The quantity is negative', $context);
            } elseif (!$quantity->isInteger()) {
                $issues[] = Issue::error(IssueCode::QuantityNotWhole, 'The quantity is not a whole number', $context);
            } elseif ($quantity->compare(Rational::fromInt(CompositionItem::MAX_QUANTITY)) > 0) {
                $issues[] = $this->quantityTooLarge($context);
            } else {
                $quantities[$code] = $quantity->toInt();
            }
        }

        return $quantities;
    }

    /**
     * @param array<string, string|int> $context
     */
    private function quantityTooLarge(array $context): Issue
    {
        return Issue::error(
            IssueCode::QuantityTooLarge,
            sprintf('The quantity is larger than %d', CompositionItem::MAX_QUANTITY),
            $context + ['max' => CompositionItem::MAX_QUANTITY]
        );
    }

    /**
     * @param Issue[] $issues
     */
    private function component(Line $line, int $quantity, OptionSet $optionSet, array &$issues): ?CompositionItem
    {
        $target = $line->resolver->resolve($optionSet);
        $context = ['line' => $line->code];

        if (null === $target) {
            $issues[] = Issue::error(IssueCode::EmptyTableCell, 'The table gives no component for these options', $context);

            return null;
        }

        $context['product'] = $target->productId;
        $product = $this->catalog->product($target->productId);

        if (null === $product) {
            $issues[] = Issue::error(IssueCode::ComponentNotFound, 'The component product does not exist', $context);

            return null;
        }

        if (!$product->active) {
            $issues[] = Issue::error(IssueCode::ComponentDisabled, 'The component product is disabled', $context);
        }

        if ($product->isKit) {
            // Its own components would never leave the stock (§6.3).
            $issues[] = Issue::error(IssueCode::ComponentIsKit, 'A kit cannot be a component of a kit', $context);
        }

        $combination = null;

        if (null !== $target->combinationId) {
            $combination = $product->combination($target->combinationId);

            if (null === $combination) {
                $issues[] = Issue::error(
                    IssueCode::ComponentCombinationNotFound,
                    'The component combination does not exist',
                    $context + ['combination' => $target->combinationId]
                );

                return null;
            }
        } elseif ([] !== $product->combinations) {
            $combination = $this->matchingCombination($line, $product, $optionSet, $context, $issues);

            if (null === $combination) {
                return null;
            }
        }

        return new CompositionItem($product, $combination, $quantity, [$line->code]);
    }

    /**
     * Specification §5.4: a mapping rule of the line comes first, else the kit option on the same
     * attribute group. A component group with neither must not change the result.
     *
     * @param array<string, string|int> $context
     * @param Issue[] $issues
     */
    private function matchingCombination(
        Line $line,
        ComponentProduct $product,
        OptionSet $optionSet,
        array $context,
        array &$issues
    ): ?ComponentCombination {
        $groups = [];

        foreach ($product->combinations as $combination) {
            $groups += $combination->attributeIds;
        }

        $rules = [];

        foreach ($line->mapping as $rule) {
            $rules[$rule->componentGroupId()] = $rule;
        }

        $wanted = [];

        foreach (array_keys($groups) as $groupId) {
            if (isset($rules[$groupId])) {
                $attributeId = $rules[$groupId]->attributeIdFor($optionSet);

                if (null === $attributeId) {
                    $issues[] = Issue::error(
                        IssueCode::MappingValueMissing,
                        'The attribute mapping has no value for these options',
                        $context + ['component_group' => $groupId]
                    );

                    return null;
                }

                $wanted[$groupId] = $attributeId;
            } elseif ($optionSet->has($groupId)) {
                $wanted[$groupId] = $optionSet->attributeId($groupId);
            }
        }

        $matches = array_values(array_filter(
            $product->combinations,
            static fn (ComponentCombination $combination): bool => [] === array_diff_assoc($wanted, $combination->attributeIds)
        ));

        if (1 === count($matches)) {
            return $matches[0];
        }

        $issues[] = [] === $matches
            ? Issue::error(IssueCode::NoMatchingCombination, 'No combination of the component matches these options', $context)
            : Issue::error(
                IssueCode::SeveralMatchingCombinations,
                'Several combinations of the component match these options',
                $context + ['matches' => count($matches)]
            );

        return null;
    }
}
