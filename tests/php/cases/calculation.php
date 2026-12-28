<?php

declare(strict_types=1);

/*
 * The fictitious kit of specification §3, then the errors of one option set. Loaded by run.php.
 * Expected values of the example come from a separate calculation in integers, written below.
 */

use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Service\KitCalculator;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Calculation\CombinationResult;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Calculation\KitResult;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\ComponentCatalog;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\ComponentCombination;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\ComponentProduct;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\Dimensions;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Composition\CompositionItem;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit\KitProduct;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\Condition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\ConditionTest;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\TestOperator;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Line;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\FixedAttribute;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\MappedOption;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ModelSettings;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Option;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionValue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Parameter;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\PriceRounding;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ReferencePattern;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\ComponentTarget;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\FixedResolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\PlaceholderResolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\TableCell;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\TableResolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

$n = static fn (string|int $value): Rational => Rational::fromString((string) $value);

// Attribute groups: 1 Colour, 2 Height, 3 Fixing, 4 Slats; 5 and 6 are used by components only.
$colours = [11 => 'GR', 12 => 'GN', 13 => 'WH'];
$heights = [21 => '103', 22 => '123', 23 => '153', 24 => '173', 25 => '193'];
$fixings = [31 => 'GD', 32 => 'PL'];
$slats = [41 => 'NO', 42 => 'GR', 43 => 'BA', 44 => 'GN'];

$makeOption = static fn (int $group, array $values): Option => new Option(
    $group,
    array_map(static fn (int $id, string|int $code): OptionValue => new OptionValue($id, (string) $code), array_keys($values), $values),
    array_key_first($values)
);
$product = static function (int $id, string $price, string $weight, int $stock, array $more = []) use ($n): ComponentProduct {
    return new ComponentProduct(
        $id,
        'Product ' . $id,
        'P' . $id,
        $n($price),
        $n($weight),
        $more['dimensions'] ?? new Dimensions($n(10), $n(20), $n('0.5')),
        $more['tax'] ?? 1,
        $stock,
        $more['active'] ?? true,
        $more['tracksStock'] ?? true,
        $more['isKit'] ?? false,
        $more['combinations'] ?? []
    );
};
// One combination per colour: price impacts 0, 1.10, 2.20; weight impacts 0, 0.1, 0.2; stock down by 5.
$perColour = static function (int $id, int $stock) use ($n, $colours): array {
    $combinations = [];

    foreach (array_keys($colours) as $index => $colour) {
        $combinations[] = new ComponentCombination(
            $id * 100 + $colour,
            [1 => $colour],
            $colours[$colour],
            '',
            $n('1.10')->multiply($n($index)),
            $n('0.1')->multiply($n($index)),
            $stock - 5 * $index
        );
    }

    return $combinations;
};

/*
 * Products, h being the position of the height: 100+h panels, 200+h posts for the ground, 300+h
 * posts for plates (one combination per colour); 400 cap; 500 plate; 600 bolt; 700 + 10*slat + h
 * slat kits.
 */
$products = [
    $product(400, '0.35', '0.02', 1000),
    $product(500, '9.90', '1.2', 60, ['dimensions' => new Dimensions($n(8), $n(8), $n('12.5'))]),
    $product(600, '0.45', '0.05', 500),
];
$panelCells = $postCells = $slatCells = [];

foreach (array_keys($heights) as $h => $height) {
    $products[] = $product(100 + $h, (string) (20 + $h), (string) (8 + $h), 0, ['combinations' => $perColour(100 + $h, 100)]);
    $products[] = $product(200 + $h, (string) (10 + $h), '3', 0, ['combinations' => $perColour(200 + $h, 90)]);
    $products[] = $product(300 + $h, (string) (7 + $h), '2', 0, ['combinations' => $perColour(300 + $h, 80)]);
    $panelCells[] = new TableCell([2 => $height], new ComponentTarget(100 + $h));
    $postCells[] = new TableCell([2 => $height, 3 => 31], new ComponentTarget(200 + $h));
    // Options in another order than the table: it must not matter.
    $postCells[] = new TableCell([3 => 32, 2 => $height], new ComponentTarget(300 + $h));

    foreach ([42 => 1, 43 => 2, 44 => 3] as $slat => $s) {
        $products[] = $product(700 + $s * 10 + $h, (string) (30 + $s), (string) (4 + $h), 40);
        $slatCells[] = new TableCell([2 => $height, 4 => $slat], new ComponentTarget(700 + $s * 10 + $h));
    }
}

$onPlates = new Condition([[new ConditionTest(3, TestOperator::Equals, [32])]]);
$withSlats = new Condition([[new ConditionTest(4, TestOperator::NotEquals, [41])]]);
$fence = new KitModel(
    'Model',
    [$makeOption(1, $colours), $makeOption(2, $heights), $makeOption(3, $fixings), $makeOption(4, $slats)],
    [new Parameter('LENGTH', 'Length', $n(25), 'm'), new Parameter('PANEL_WIDTH', 'Panel width', $n('2.5'), 'm')],
    // Not in evaluation order on purpose: caps read posts, which read panels.
    [
        new Line('caps', 'Post caps', new FixedResolver(new ComponentTarget(400)), 'line(posts)'),
        new Line('posts', 'Posts', new TableResolver([2, 3], $postCells), 'line(panels) + 1'),
        new Line('panels', 'Panels', new TableResolver([2], $panelCells), 'ceil(LENGTH / PANEL_WIDTH)'),
        new Line('base_plates', 'Base plates', new FixedResolver(new ComponentTarget(500)), 'line(posts)', $onPlates),
        new Line('bolts', 'Anchor bolts', new FixedResolver(new ComponentTarget(600)), 'line(base_plates) * 4', $onPlates),
        new Line('slats', 'Slats', new TableResolver([2, 4], $slatCells), 'line(panels)', $withSlats),
    ],
    [],
    new ModelSettings(
        new ReferencePattern('{product.reference}-{option:1}-{option:2}-{option:3}-{option:4}'),
        PriceRounding::toCent(),
        updateDimensions: true
    )
);
$kitProduct = new KitProduct(1, 'KIT25', $n('100'), $n('5'), 1);
$catalog = new ComponentCatalog($products);
$calculator = new KitCalculator();
$result = $calculator->calculate($fence, [], $kitProduct, $catalog);

$check(count($result->combinations) === 120 && !$result->hasError() && [] === $result->issues, 'The example gives 120 combinations without error.');

$position = 0;

foreach (array_keys($colours) as $c => $colour) {
    foreach (array_keys($heights) as $h => $height) {
        foreach ([31, 32] as $fixing) {
            foreach ([41, 42, 43, 44] as $s => $slat) {
                $combination = $result->combinations[$position++];
                $ground = 31 === $fixing;
                $post = ($ground ? 200 : 300) + $h;
                $expected = [
                    '400-0' => 11,
                    $post . '-' . ($post * 100 + $colour) => 11,
                    (100 + $h) . '-' . ((100 + $h) * 100 + $colour) => 10,
                ];
                $cents = 11 * 35 + 11 * ((($ground ? 10 : 7) + $h) * 100 + 110 * $c) + 10 * ((20 + $h) * 100 + 110 * $c);
                $grams = 11 * 20 + 11 * (($ground ? 3000 : 2000) + 100 * $c) + 10 * ((8 + $h) * 1000 + 100 * $c);
                $stock = min(intdiv(1000, 11), intdiv(($ground ? 90 : 80) - 5 * $c, 11), intdiv(100 - 5 * $c, 10));

                if (!$ground) {
                    $expected += ['500-0' => 11, '600-0' => 44];
                    $cents += 11 * 990 + 44 * 45;
                    $grams += 11 * 1200 + 44 * 50;
                    $stock = min($stock, intdiv(60, 11), intdiv(500, 44));
                }

                if ($s > 0) {
                    $expected[(700 + $s * 10 + $h) . '-0'] = 10;
                    $cents += 10 * (30 + $s) * 100;
                    $grams += 10 * (4 + $h) * 1000;
                    $stock = min($stock, 4);
                }

                $actual = [];

                foreach ($combination->composition->components as $component) {
                    $actual[$component->key()] = $component->quantity;
                }

                $label = "$colour-$height-$fixing-$slat";
                $totals = $combination->totals;
                $check($combination->optionSet->signature() === $label, "Option set $label.");
                $check($actual === $expected, "Composition of $label.");
                $check($totals->price->equals($n($cents)->divide($n(100))), "Price of $label.");
                $check($totals->priceImpact->equals($n($cents - 10000)->divide($n(100))), "Price impact of $label.");
                $check($totals->weight->equals($n($grams)->divide($n(1000))), "Weight of $label.");
                $check($totals->weightImpact->equals($n($grams - 5000)->divide($n(1000))), "Weight impact of $label.");
                $check($totals->quantity === $stock, "Quantity of $label: {$totals->quantity}, expected $stock.");
                $check($totals->reference === "KIT25-{$colours[$colour]}-{$heights[$height]}-{$fixings[$fixing]}-{$slats[$slat]}", "Reference of $label.");
            }
        }
    }
}

$sides = $result->dimensions;
$check([$sides?->width->toString(), $sides?->height->toString(), $sides?->depth->toString()] === ['10', '20', '12.5'], 'Dimensions: largest value of each side.');

$panelCount = static function (string $length) use ($calculator, $fence, $kitProduct, $catalog, $n): int {
    foreach ($calculator->calculate($fence, ['LENGTH' => $n($length)], $kitProduct, $catalog)->combinations[0]->composition->components as $component) {
        if (['panels'] === $component->lineCodes) {
            return $component->quantity;
        }
    }

    return 0;
};
$check($panelCount('50') === 20 && $panelCount('100') === 40, 'A kit gives its own parameter value.');
$check($panelCount('25.01') === 11, 'An incomplete panel counts as one.');

// Small kits for the rest: one option on group 1 with two values.
$small = static function (array $lines, array $products, array $more = []) use ($makeOption, $n, $kitProduct, $calculator): KitResult {
    return $calculator->calculate(
        new KitModel(
            'Model',
            [$makeOption(1, [11 => 'GR', 12 => 'GN'])],
            [new Parameter('ZERO', 'Zero', $n(0)), new Parameter('A', 'A', $n('2.5'))],
            $lines,
            [],
            new ModelSettings(
                new ReferencePattern($more['pattern'] ?? '{product.reference}-{option:1}'),
                $more['rounding'] ?? PriceRounding::toCent(),
                $more['untracked'] ?? 0
            )
        ),
        $more['parameters'] ?? [],
        $more['kit'] ?? $kitProduct,
        new ComponentCatalog($products)
    );
};
$fixed = static fn (string $code, int $productId, string $formula = '1', array $mapping = [], ?int $combinationId = null, ?Condition $condition = null): Line => new Line(
    $code,
    $code,
    new FixedResolver(new ComponentTarget($productId, $combinationId)),
    $formula,
    $condition,
    $mapping
);
$codesOf = static fn (CombinationResult $combination): array => array_map(
    static fn (Issue $issue): string => $issue->severity->value . ':' . $issue->code,
    $combination->issues
);
$combo = static fn (int $id, array $attributes): ComponentCombination => new ComponentCombination($id, $attributes, 'C' . $id, '', $n(0), $n(0), 10);
$withCombos = static fn (ComponentCombination ...$combinations): ComponentProduct => $product(1000, '1', '1', 1, ['combinations' => $combinations]);
$plain = $product(1000, '10', '1', 10);
$onlyGreen = new TableResolver([1], [new TableCell([1 => 12], new ComponentTarget(1000))]);
$placeholder = new Line('later', 'later', new PlaceholderResolver(), '3');

// Issues of the first combination (value 11).
foreach ([
    'negative quantity' => [[$fixed('a', 1000, '-1')], [$plain], ['error:quantity_negative']],
    'quantity with decimals' => [[$fixed('a', 1000, 'A')], [$plain], ['error:quantity_not_whole']],
    'huge quantity' => [[$fixed('a', 1000, '1000001')], [$plain], ['error:quantity_too_large']],
    'division by zero, dependent line silent' => [[$fixed('a', 1000, '1 / ZERO'), $fixed('b', 1000, 'line(a)')], [$plain], ['error:formula_division_by_zero']],
    'empty table cell' => [[new Line('a', 'a', $onlyGreen, '1')], [$plain], ['error:empty_table_cell']],
    'unknown product' => [[$fixed('a', 999)], [$plain], ['error:component_not_found']],
    'disabled product' => [[$fixed('a', 1000)], [$product(1000, '1', '1', 1, ['active' => false])], ['error:component_disabled']],
    'kit as a component' => [[$fixed('a', 1000)], [$product(1000, '1', '1', 1, ['isKit' => true])], ['error:component_is_kit']],
    'kit inside itself' => [[$fixed('a', 1)], [$product(1, '1', '1', 1)], ['error:component_is_kit']],
    'unknown combination' => [[$fixed('a', 1000, combinationId: 9)], [$withCombos($combo(1, [1 => 11]))], ['error:component_combination_not_found']],
    'combination of a simple product' => [[$fixed('a', 1000, combinationId: 9)], [$plain], ['error:component_combination_not_found']],
    'no matching combination' => [[$fixed('a', 1000)], [$withCombos($combo(1, [1 => 12]))], ['error:no_matching_combination']],
    'several matching combinations' => [[$fixed('a', 1000)], [$withCombos($combo(1, [1 => 11, 5 => 51]), $combo(2, [1 => 11, 5 => 52]))], ['error:several_matching_combinations']],
    'mapping without value' => [[$fixed('a', 1000, '1', [new MappedOption(5, 1, [12 => 51])])], [$withCombos($combo(1, [5 => 51]))], ['error:mapping_value_missing']],
    'nothing in it' => [[$fixed('a', 1000, '0')], [$plain], ['error:empty_composition']],
    'only a line without component' => [[$placeholder], [$plain], ['error:placeholder_line']],
    'a line without component beside another' => [[$placeholder, $fixed('a', 1000, 'line(later)')], [$plain], ['error:placeholder_line']],
    'quantity of 18 digits' => [[$fixed('a', 1000, '999999999999999999')], [$plain], ['error:quantity_too_large']],
    'negative quantity of 15 digits' => [[$fixed('a', 1000, '-999999999999999')], [$plain], ['error:quantity_negative']],
    'quantity with a huge denominator' => [[$fixed('a', 1000, '999999999999999988 / 999999999999999989')], [$plain], ['error:quantity_not_whole']],
    'two lines above the limit together' => [[$fixed('a', 1000, '600000'), $fixed('b', 1000, '600000')], [$plain], ['error:quantity_too_large']],
    'negative price' => [[$fixed('a', 1000)], [$product(1000, '-5', '1', 1)], ['error:negative_price']],
    'negative weight' => [[$fixed('a', 1000)], [$product(1000, '5', '-1', 1)], ['error:negative_weight']],
    'other tax rule' => [[$fixed('a', 1000)], [$product(1000, '1', '1', 1, ['tax' => 2])], ['warning:different_tax_rule']],
    'price too large' => [[$fixed('a', 1000, '999999')], [$product(1000, '99999999999999.99', '1', 1)], ['error:amount_too_large']],
] as $case => [$caseLines, $caseProducts, $expected]) {
    $first = $small($caseLines, $caseProducts)->combinations[0];
    $actual = $codesOf($first);
    $check($actual === $expected, "Kit with $case: got [" . implode(', ', $actual) . '].');
    $check($first->hasError() === (null === $first->totals), "Kit with $case: totals only without error.");
}

// An error in one combination blocks the kit but leaves the others computed.
$partial = $small([new Line('a', 'a', $onlyGreen, '1')], [$plain]);
$check($partial->hasError() && !$partial->combinations[1]->hasError() && null !== $partial->combinations[1]->totals, 'Errors stay on their combination.');

// A quantity of 0 needs no component; a line out of its condition counts for 0.
$green = new Condition([[new ConditionTest(1, TestOperator::Equals, [12])]]);
$kit = $small([$fixed('a', 1000), $fixed('b', 999, '0'), $fixed('c', 999, 'line(d) * 2'), $fixed('d', 999, '5', condition: $green)], [$plain]);
$check([] === $codesOf($kit->combinations[0]), 'No component is looked for when the quantity is 0.');

// Mapping: explicit, fixed, and a rule that replaces the shared group.
$combinationIds = static fn (KitResult $kit): array => array_map(
    static fn (CombinationResult $combination): int => $combination->composition->components[0]->combinationId(),
    $kit->combinations
);
$kit = $small(
    [$fixed('a', 1000, '1', [new MappedOption(5, 1, [11 => 51, 12 => 52]), new FixedAttribute(6, 61)])],
    [$withCombos($combo(1, [5 => 51, 6 => 61]), $combo(2, [5 => 52, 6 => 61]), $combo(3, [5 => 52, 6 => 62]))]
);
$check($combinationIds($kit) === [1, 2], 'Explicit and fixed mapping.');
$kit = $small([$fixed('a', 1000, '1', [new FixedAttribute(1, 12)])], [$withCombos($combo(1, [1 => 11]), $combo(2, [1 => 12]))]);
$check($combinationIds($kit) === [2, 2], 'A mapping rule comes before the shared attribute group.');

// The same component on two lines is one component, counted once in the stock.
$first = $small([$fixed('a', 1000, '2'), $fixed('b', 1000, '3')], [$plain])->combinations[0];
$component = $first->composition->components[0];
$check(count($first->composition->components) === 1 && $component->quantity === 5 && $component->lineCodes === ['a', 'b'], 'Same component on two lines: quantities added.');
$check($first->totals->quantity === 2, 'Same component on two lines: 10 in stock make 2 kits of 5, not 3.');

// Stock.
$quantity = static fn (KitResult $kit): int => $kit->combinations[0]->totals->quantity;
$virtual = $product(1001, '1', '0', 0, ['tracksStock' => false]);
$check($quantity($small([$fixed('a', 1000)], [$product(1000, '1', '1', -3)])) === 0, 'A negative component stock gives 0.');
$check($quantity($small([$fixed('a', 1000), $fixed('b', 1001)], [$plain, $virtual])) === 10, 'An untracked component does not limit the kit.');
$check($quantity($small([$fixed('a', 1001)], [$virtual], ['untracked' => 99])) === 99, 'Fixed quantity when nothing is tracked.');

// Rounding of 3 x 0.333333 = 0.999999, and of 2 x 0.333333 = 0.666666 to the nearest half.
$third = $product(1000, '0.333333', '0', 1);

foreach ([['3', '1', PriceRounding::toCent()], ['3', '0.999999', PriceRounding::none()], ['2', '0.5', PriceRounding::toStep($n('0.5'))]] as [$count, $expected, $rounding]) {
    $price = $small([$fixed('a', 1000, $count)], [$third], ['rounding' => $rounding])->combinations[0]->totals->price->toString();
    $check($price === $expected, "Price rounded to $price, expected $expected.");
}

// References.
$withPattern = static fn (string $pattern): KitResult => $small([$fixed('a', 1000)], [$plain], ['pattern' => $pattern]);
$check($withPattern('')->combinations[0]->totals->reference === null, 'No pattern: references are kept.');
$check($codesOf($withPattern('SAME')->combinations[1]) === ['warning:duplicate_reference'], 'Duplicate references are reported.');
$check($withPattern('{param:A}/{option:1}')->combinations[0]->totals->reference === '2.5/GR', 'Parameter token.');

foreach ([64 => [], 65 => ['error:reference_too_long']] as $length => $expected) {
    $long = new KitProduct(1, str_repeat('é', $length - 3), $n(0), $n(0), 1);
    $check($codesOf($small([$fixed('a', 1000)], [$plain], ['kit' => $long])->combinations[0]) === $expected, "Reference of $length characters.");
}

$large = static fn (string $value): KitResult => $small([$fixed('a', 1000)], [$plain], ['pattern' => '{param:A}', 'parameters' => ['A' => $n($value)]]);
$check($large('99999999999999')->combinations[0]->totals?->reference === '99999999999999', 'A large parameter in a reference.');
$check($large('0.' . str_repeat('9', 18))->combinations[0]->totals?->reference === '1', 'A parameter with 18 decimals in a reference.');

// Kit level.
$kit = $small([$fixed('a', 1000)], [$plain], ['parameters' => ['OLD' => $n(1)]]);
$kitCodes = array_map(static fn (Issue $issue): string => $issue->severity->value . ':' . $issue->code . ':' . $issue->context['parameter'], $kit->issues);
$check($kitCodes === ['warning:unknown_kit_parameter:OLD', 'warning:zero_parameter:ZERO'] && !$kit->hasError(), 'Unknown and zero parameters are warnings.');
$check([] === $small([$fixed('a', 1000)], [$plain], ['parameters' => ['ZERO' => $n(1)]])->issues, 'A value set on the kit clears the warning.');
$check(null === $kit->dimensions, 'Dimensions are left alone by default.');
$kit = $small([$fixed('a', 1000, 'line(a)')], [$plain]);
$check($kit->hasError() && [] === $kit->combinations, 'An invalid model is not computed.');

// Names and references of the components to prepare.
$component = new CompositionItem($product(9, '1', '1', 1), $combo(3, [1 => 11]), 1, ['a']);
$check($component->name() === 'Product 9 - C3' && $component->reference() === 'P9', 'A combination without reference uses the one of its product.');
