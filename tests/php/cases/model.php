<?php

declare(strict_types=1);

/*
 * Structure of a kit model and option sets (specification §5.1 to §5.6). Loaded by run.php.
 */

use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\CircularReferenceException;
use DrSoftFr\Module\KitBuilder\Domain\Service\LineSorter;
use DrSoftFr\Module\KitBuilder\Domain\Service\ModelValidator;
use DrSoftFr\Module\KitBuilder\Domain\Service\OptionSetGenerator;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\Condition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\ConditionTest;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\TestOperator;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Line;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\FixedAttribute;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Mapping\MappedOption;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ModelSettings;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Option;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionSet;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\OptionValue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Parameter;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\PriceRounding;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ReferencePattern;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\ComponentTarget;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\FixedResolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\TableCell;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\TableResolver;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

$option = static function (int $group, array $values, ?int $default = null): Option {
    $list = [];

    foreach ($values as $id => $code) {
        $list[] = new OptionValue($id, (string) $code);
    }

    return new Option($group, $list, $default ?? array_key_first($values));
};
$is = static fn (int $group, int $value): ConditionTest => new ConditionTest($group, TestOperator::Equals, [$value]);
$isNot = static fn (int $group, int $value): ConditionTest => new ConditionTest($group, TestOperator::NotEquals, [$value]);
$any = static fn (int $group, int ...$values): ConditionTest => new ConditionTest($group, TestOperator::In, $values);

// Conditions: OR of ANDs.
$set = new OptionSet([1 => 11, 2 => 21]);
$check((new Condition([[$is(1, 11), $is(2, 21)]]))->matches($set), 'All the tests of a group pass.');
$check(!(new Condition([[$is(1, 11), $is(2, 22)]]))->matches($set), 'One test of the only group fails.');
$check((new Condition([[$is(1, 12)], [$isNot(2, 22)]]))->matches($set), 'The second group passes.');
$check((new Condition([[$any(1, 12, 11)]]))->matches($set) && !(new Condition([[$any(1, 12, 13)]]))->matches($set), 'Operator in.');
$check(!(new Condition([[$isNot(1, 11)]]))->matches($set), 'Operator not equals.');

// Signatures do not depend on the order, and sort numbers as numbers.
$check($set->signature() === '11-21' && OptionSet::signatureOf([100, 21, 9]) === '9-21-100', 'Signatures are sorted by ID.');

// Line order and cycles.
$check((new LineSorter())->sort(['a' => ['b'], 'b' => ['c'], 'c' => []]) === ['c', 'b', 'a'], 'A line comes after the lines it reads.');

foreach ([
    [['a' => ['a']], ['a', 'a']],
    [['x' => ['a'], 'a' => ['b'], 'b' => ['a']], ['a', 'b', 'a']],
] as [$references, $path]) {
    $found = null;

    try {
        (new LineSorter())->sort($references);
    } catch (CircularReferenceException $e) {
        $found = $e->path;
    }

    $check($found === $path, 'A cycle must be refused, with the lines of the cycle only.');
}

// Validation: a valid model, then one change at a time.
$base = [
    'options' => [$option(1, [11 => 'GR', 12 => 'GN']), $option(2, [21 => 'S', 22 => 'L'])],
    'parameters' => [new Parameter('LENGTH', 'Length', Rational::fromInt(25), 'm')],
    'lines' => [new Line('panels', 'Panels', new FixedResolver(new ComponentTarget(1)), 'LENGTH')],
    'exclusions' => [],
    'pattern' => '{product.reference}-{option:1}-{option:2}-{param:LENGTH}',
];
$codes = static function (array $changes) use ($base): array {
    $parts = $changes + $base;
    $issues = (new ModelValidator())->validate(new KitModel(
        'Model',
        $parts['options'],
        $parts['parameters'],
        $parts['lines'],
        $parts['exclusions'],
        new ModelSettings(new ReferencePattern($parts['pattern']), PriceRounding::toCent())
    ));

    return array_values(array_unique(array_map(static fn (Issue $issue): string => $issue->code, $issues)));
};
$line = static fn (string $code, string $formula = '1', ...$more): Line => new Line(
    $code,
    $code,
    $more['resolver'] ?? new FixedResolver(new ComponentTarget(1)),
    $formula,
    $more['condition'] ?? null,
    $more['mapping'] ?? [],
    $more['active'] ?? true
);
$cell = static fn (array $values, int $product = 1): TableCell => new TableCell($values, new ComponentTarget($product));
$table = static fn (array $groups, TableCell ...$cells): Line => $line('panels', '1', resolver: new TableResolver($groups, $cells));
$many = array_combine(range(1000, 1099), range(1, 100));
$parameter = static fn (string $code): Parameter => new Parameter($code, $code, Rational::fromInt(1));

$check($codes([]) === [], 'The base model must be valid.');
$check($codes(['pattern' => '']) === [], 'An empty reference pattern is valid.');

foreach ([
    'no option' => [['options' => [], 'pattern' => ''], ['no_option']],
    'same option twice' => [['options' => [$option(1, [11 => 'GR']), $option(1, [12 => 'GN'])], 'pattern' => ''], ['duplicate_option']],
    'option without value' => [['options' => [new Option(1, [], null)], 'pattern' => ''], ['option_without_value']],
    'same value twice' => [['options' => [new Option(1, [new OptionValue(11, 'A'), new OptionValue(11, 'B')], 11)], 'pattern' => ''], ['duplicate_option_value']],
    'value code with a space' => [['options' => [$option(1, [11 => 'G R'])], 'pattern' => ''], ['invalid_code']],
    'empty value code' => [['options' => [$option(1, [11 => ''])], 'pattern' => ''], ['invalid_code']],
    'same value code, other case' => [['options' => [$option(1, [11 => 'GR', 12 => 'gr'])], 'pattern' => ''], ['duplicate_code']],
    'no default value' => [['options' => [new Option(1, [new OptionValue(11, 'A')], null)], 'pattern' => ''], ['invalid_default_value']],
    'default value not used' => [['options' => [$option(1, [11 => 'A'], 99)], 'pattern' => ''], ['invalid_default_value']],
    'too many combinations' => [['options' => [$option(1, $many), $option(2, $many)], 'pattern' => ''], ['too_many_option_sets']],
    'everything excluded' => [['exclusions' => [new Condition([[$any(1, 11, 12)]])]], ['everything_excluded']],
    'parameter named like a function' => [['parameters' => [...$base['parameters'], $parameter('ceil')]], ['reserved_code']],
    'parameter code with a hyphen' => [['parameters' => [...$base['parameters'], $parameter('A-B')]], ['invalid_code']],
    'same parameter twice' => [['parameters' => [...$base['parameters'], $parameter('Length')]], ['duplicate_code']],
    'no line' => [['lines' => []], ['no_line']],
    'only a disabled line' => [['lines' => [$line('panels', active: false)]], ['no_line']],
    'same line code twice' => [['lines' => [$line('panels'), $line('PANELS')]], ['duplicate_code']],
    'formula error' => [['lines' => [$line('panels', '1 +')]], ['formula_unexpected_end']],
    'unknown parameter' => [['lines' => [$line('panels', 'WIDTH')]], ['formula_unknown_parameter']],
    'unknown line' => [['lines' => [$line('panels', 'line(posts)')]], ['formula_unknown_line']],
    'disabled line read' => [['lines' => [$line('panels', 'line(posts)'), $line('posts', active: false)]], ['disabled_line_referenced']],
    'cycle' => [['lines' => [$line('panels', 'line(posts)'), $line('posts', 'line(panels)')]], ['circular_reference']],
    'condition without test' => [['lines' => [$line('panels', condition: new Condition([[]]))]], ['empty_condition']],
    'condition without group' => [['lines' => [$line('panels', condition: new Condition([]))]], ['empty_condition']],
    'condition on an unknown option' => [['lines' => [$line('panels', condition: new Condition([[$is(9, 91)]]))]], ['unknown_option']],
    'condition on an unknown value' => [['lines' => [$line('panels', condition: new Condition([[$is(1, 19)]]))]], ['unknown_option_value']],
    'exclusion on an unknown value' => [['exclusions' => [new Condition([[$is(1, 19)]])]], ['unknown_option_value']],
    'empty table' => [['lines' => [$table([1])]], ['empty_table']],
    'table on an unknown option' => [['lines' => [$table([9], $cell([9 => 1]))]], ['unknown_option']],
    'table cell with a missing option' => [['lines' => [$table([1, 2], $cell([1 => 11]))]], ['invalid_table_cell']],
    'table cell with an unknown value' => [['lines' => [$table([1], $cell([1 => 19]))]], ['unknown_option_value']],
    'same table cell twice' => [['lines' => [$table([1], $cell([1 => 11]), $cell([1 => 11], 2))]], ['duplicate_table_cell']],
    'two mapping rules for one group' => [['lines' => [$line('panels', mapping: [new FixedAttribute(5, 51), new FixedAttribute(5, 52)])]], ['duplicate_mapping']],
    'mapping from an unknown option' => [['lines' => [$line('panels', mapping: [new MappedOption(5, 9, [91 => 51])])]], ['unknown_option']],
    'mapping from an unknown value' => [['lines' => [$line('panels', mapping: [new MappedOption(5, 1, [19 => 51])])]], ['unknown_option_value']],
    'unknown reference token' => [['pattern' => '{option:9}'], ['unknown_reference_token']],
    'forbidden character in the pattern' => [['pattern' => 'A=B'], ['invalid_reference_pattern']],
    'unclosed token' => [['pattern' => 'A{option:1'], ['invalid_reference_pattern']],
    'label too long' => [['lines' => [new Line('panels', str_repeat('é', 256), new FixedResolver(new ComponentTarget(1)), '1')]], ['text_too_long']],
    'unit too long' => [['parameters' => [new Parameter('LENGTH', 'Length', Rational::fromInt(1), str_repeat('m', 33))]], ['text_too_long']],
    'long formula on a disabled line' => [['lines' => [$line('panels'), $line('later', str_repeat('1', 1001), active: false)]], ['text_too_long']],
    'parameter with 7 decimals' => [['parameters' => [new Parameter('LENGTH', 'Length', Rational::fromString('0.0000001'))]], ['invalid_number']],
    'parameter with 15 digits' => [['parameters' => [new Parameter('LENGTH', 'Length', Rational::fromString('100000000000000'))]], ['invalid_number']],
    'several problems at once' => [['parameters' => [], 'lines' => [$line('a', '1 +'), $line('b', '2 2')], 'pattern' => ''], ['formula_unexpected_end', 'formula_unexpected_token']],
] as $case => [$changes, $expected]) {
    $actual = $codes($changes);
    $check($actual === $expected, "Model with $case: got [" . implode(', ', $actual) . '].');
}

$check($codes(['lines' => [$line('panels'), $line('later', '1 +', active: false)]]) === [], 'A disabled line can be left unfinished.');

foreach ([2147483647 => [], 2147483648 => ['invalid_number']] as $quantity => $expected) {
    $issues = (new ModelValidator())->validate(new KitModel(
        'Model',
        $base['options'],
        $base['parameters'],
        $base['lines'],
        [],
        new ModelSettings(new ReferencePattern(''), PriceRounding::none(), $quantity)
    ));
    $check(array_map(static fn (Issue $issue): string => $issue->code, $issues) === $expected, "Untracked stock quantity $quantity.");
}

// Generation: order and exclusions.
$settings = new ModelSettings(new ReferencePattern(''), PriceRounding::none());
$model = new KitModel('Model', $base['options'], [], [], [new Condition([[$is(1, 12), $is(2, 22)]])], $settings);
$signatures = array_map(static fn (OptionSet $optionSet): string => $optionSet->signature(), (new OptionSetGenerator())->generate($model));
$check($signatures === ['11-21', '11-22', '12-21'], 'Cartesian product minus the exclusion.');

$largest = new KitModel('Model', [$option(1, array_combine(range(1, 50), range(1, 50))), $option(2, array_combine(range(101, 200), range(1, 100)))], [], [], [], $settings);
$check((new OptionSetGenerator())->count($largest) === OptionSetGenerator::MAX_OPTION_SETS, 'The limit itself is accepted.');
