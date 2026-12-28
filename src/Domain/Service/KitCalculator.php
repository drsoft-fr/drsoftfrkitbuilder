<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Service;

use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Number\NumberOverflowException;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Calculation\CombinationResult;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Calculation\CombinationTotals;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Calculation\KitResult;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\ComponentCatalog;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\Dimensions;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Composition\Composition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\IssueCode;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit\KitProduct;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ReferencePattern;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Computes a whole kit from data given in, without reading or writing anything.
 */
final class KitCalculator
{
    public function __construct(
        private readonly ModelValidator $validator = new ModelValidator(),
        private readonly OptionSetGenerator $generator = new OptionSetGenerator()
    ) {
    }

    /**
     * @param array<string, Rational> $kitParameters Values set on the kit; the others keep the model's default
     */
    public function calculate(
        KitModel $model,
        array $kitParameters,
        KitProduct $kitProduct,
        ComponentCatalog $catalog
    ): KitResult {
        $issues = $this->validator->validate($model);

        if (Issue::hasError($issues)) {
            return new KitResult([], $issues);
        }

        $parameters = [];

        foreach ($model->parameters as $parameter) {
            $parameters[$parameter->code] = $kitParameters[$parameter->code] ?? $parameter->defaultValue;
        }

        foreach (array_keys(array_diff_key($kitParameters, $parameters)) as $code) {
            $issues[] = Issue::warning(
                IssueCode::UnknownKitParameter,
                sprintf('The model has no parameter "%s"', $code),
                ['parameter' => $code]
            );
        }

        foreach ($parameters as $code => $value) {
            if (0 === $value->sign()) {
                // Often a value nobody filled in: a kit of length 0 still has one post.
                $issues[] = Issue::warning(
                    IssueCode::ZeroParameter,
                    sprintf('The parameter "%s" is 0', $code),
                    ['parameter' => $code]
                );
            }
        }

        $resolver = new CompositionResolver($model, $parameters, $catalog);
        $combinations = [];

        foreach ($this->generator->generate($model) as $optionSet) {
            $combinations[] = $this->combination($model, $parameters, $kitProduct, $resolver, $optionSet);
        }

        $combinations = $this->reportDuplicateReferences($combinations);

        return new KitResult(
            $combinations,
            $issues,
            $model->settings->updateDimensions ? $this->dimensions($combinations) : null
        );
    }

    /**
     * @param array<string, Rational> $parameters
     */
    private function combination(
        KitModel $model,
        array $parameters,
        KitProduct $kitProduct,
        CompositionResolver $resolver,
        OptionSet $optionSet
    ): CombinationResult {
        $resolved = $resolver->resolve($optionSet);
        $composition = $resolved->composition;
        $issues = [...$resolved->issues, ...$this->componentIssues($composition, $kitProduct)];

        // Would be sold for 0. Not repeated when an error already explains it.
        if ($composition->isEmpty() && !Issue::hasError($issues)) {
            $issues[] = Issue::error(IssueCode::EmptyComposition, 'The kit has no component');
        }

        $reference = $this->reference($model, $parameters, $kitProduct, $optionSet);

        if (null !== $reference && mb_strlen($reference, 'UTF-8') > ReferencePattern::MAX_LENGTH) {
            $issues[] = Issue::error(
                IssueCode::ReferenceTooLong,
                sprintf('The reference is longer than %d characters', ReferencePattern::MAX_LENGTH),
                ['reference' => $reference, 'max' => ReferencePattern::MAX_LENGTH]
            );
        }

        $totals = null;

        if (!Issue::hasError($issues)) {
            try {
                $totals = $this->totals($model, $kitProduct, $composition, $reference);
                $negative = $this->negativeTotals($totals);

                if ([] !== $negative) {
                    $totals = null;
                    $issues = [...$issues, ...$negative];
                }
            } catch (NumberOverflowException) {
                $issues[] = Issue::error(IssueCode::AmountTooLarge, 'The price or the weight is too large');
            }
        }

        return new CombinationResult($optionSet, $composition, $totals, $issues);
    }

    /**
     * Comes from a component whose negative impact is larger than its product's price or weight.
     *
     * @return Issue[]
     */
    private function negativeTotals(CombinationTotals $totals): array
    {
        $issues = [];

        if ($totals->price->sign() < 0) {
            $issues[] = Issue::error(IssueCode::NegativePrice, 'The kit price is negative', ['price' => $totals->price->toString()]);
        }

        if ($totals->weight->sign() < 0) {
            $issues[] = Issue::error(IssueCode::NegativeWeight, 'The kit weight is negative', ['weight' => $totals->weight->toString()]);
        }

        return $issues;
    }

    private function totals(
        KitModel $model,
        KitProduct $kitProduct,
        Composition $composition,
        ?string $reference
    ): CombinationTotals {
        $price = $model->settings->priceRounding->apply($composition->price());
        $weight = $composition->weight();

        return new CombinationTotals(
            $price,
            $price->subtract($kitProduct->price),
            $weight,
            $weight->subtract($kitProduct->weight),
            $reference,
            $composition->availableQuantity($model->settings->untrackedStockQuantity)
        );
    }

    /**
     * @return Issue[]
     */
    private function componentIssues(Composition $composition, KitProduct $kitProduct): array
    {
        $issues = [];

        foreach ($composition->components as $component) {
            $context = ['line' => $component->lineCodes[0], 'product' => $component->product->id];

            if ($component->product->id === $kitProduct->id && !$component->product->isKit) {
                $issues[] = Issue::error(IssueCode::ComponentIsKit, 'A kit cannot be a component of itself', $context);
            }

            if ($component->product->taxRulesGroupId !== $kitProduct->taxRulesGroupId) {
                $issues[] = Issue::warning(
                    IssueCode::DifferentTaxRule,
                    'The component and the kit have different tax rules',
                    $context
                );
            }
        }

        return $issues;
    }

    /**
     * @param array<string, Rational> $parameters
     */
    private function reference(KitModel $model, array $parameters, KitProduct $kitProduct, OptionSet $optionSet): ?string
    {
        $pattern = $model->settings->referencePattern;

        if ($pattern->isEmpty()) {
            return null;
        }

        $codes = [];

        foreach ($model->options as $option) {
            $groupId = $option->attributeGroupId;
            $codes[$groupId] = $option->value($optionSet->attributeId($groupId))?->code ?? '';
        }

        return $pattern->render($kitProduct->reference, $codes, $parameters);
    }

    /**
     * PrestaShop accepts duplicate references: a warning, compared without case.
     *
     * @param CombinationResult[] $combinations
     *
     * @return CombinationResult[]
     */
    private function reportDuplicateReferences(array $combinations): array
    {
        $indexes = [];

        foreach ($combinations as $index => $combination) {
            $reference = $combination->totals?->reference;

            if (null !== $reference) {
                $indexes[mb_strtolower($reference, 'UTF-8')][] = $index;
            }
        }

        foreach ($indexes as $sameReference) {
            if (count($sameReference) < 2) {
                continue;
            }

            foreach ($sameReference as $index) {
                $combinations[$index] = $combinations[$index]->withIssue(Issue::warning(
                    IssueCode::DuplicateReference,
                    'Several combinations have this reference',
                    ['reference' => (string) $combinations[$index]->totals?->reference]
                ));
            }
        }

        return $combinations;
    }

    /**
     * @param CombinationResult[] $combinations
     */
    private function dimensions(array $combinations): ?Dimensions
    {
        $envelope = null;

        foreach ($combinations as $combination) {
            $dimensions = $combination->composition->dimensions();

            if (null !== $dimensions) {
                $envelope = null === $envelope ? $dimensions : $envelope->envelope($dimensions);
            }
        }

        return $envelope;
    }
}
