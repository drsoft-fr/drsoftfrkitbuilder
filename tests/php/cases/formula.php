<?php

declare(strict_types=1);

/*
 * Exact numbers and formula engine (specification §5.5). Loaded by run.php, which provides $check.
 */

use DrSoftFr\Module\KitBuilder\Domain\Exception\Formula\FormulaException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Number\NumberConstraintException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Number\NumberOverflowException;
use DrSoftFr\Module\KitBuilder\Domain\Formula\EvaluationContext;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Formula;
use DrSoftFr\Module\KitBuilder\Domain\Formula\FormulaError;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

$number = static fn (string $value): Rational => Rational::fromString($value);

foreach (['25' => '25', '-2.50' => '-2.5', '0.000' => '0', '-0' => '0', '007.10' => '7.1', '12.340000' => '12.34'] as $input => $expected) {
    $check($number((string) $input)->toString() === $expected, "Number $input must read as $expected.");
}

foreach (['', ' 1', '1.', '.5', '1e3', "1\n", '1,5', '٣'] as $input) {
    try {
        $number($input);
        $check(false, "\"$input\" must be refused as a number.");
    } catch (NumberConstraintException) {
        $check(true, '');
    }
}

$check($number('10')->divide($number('3'))->multiply($number('3'))->equals($number('10')), '10 / 3 * 3 must be exactly 10.');
$check($number('1')->divide($number('-4'))->toString() === '-0.25', 'The sign must stay on the numerator.');
$check($number('2')->divide($number('3'))->toFixed(6) === '0.666667', 'toFixed must round.');
$check($number('-0.005')->toFixed(2) === '-0.01' && $number('0.004')->toFixed(2) === '0.00', 'toFixed must round halves away from zero.');
$fine = $number('999999999999999988')->divide($number('999999999999999989'));
$check($fine->toString() === '1' && $fine->negate()->toFixed(2) === '-1.00', 'A huge denominator can be printed.');
$check($number('1')->divide($number('999999999999999989')->multiply($number('9')))->toFixed(9) === '0.000000000', 'The largest denominators can be printed.');
$check($number('2')->divide($number('3'))->toFixed(9) === '0.666666667' && $number('0.125')->toFixed(2) === '0.13', 'Printed numbers are rounded, halves up.');

$check($number('99999999999999')->compare($number('0.000001')) === 1 && $number('0.000001')->compare($number('99999999999999')) === -1, 'Very distant numbers can be compared.');
$check($number('-2.5')->compare($number('-2.4')) === -1 && $number('2.4')->compare($number('2.5')) === -1 && $number('2.50')->compare($number('2.5')) === 0, 'Close numbers are compared exactly.');

$check($number('-0.0000001')->toString() === '0', 'A rounded zero must have no sign.');

foreach (['999999999999999999' => '999999999999999999', '-999999999999.999999' => '-999999999999.999999', '0.9999999' => '1', '-1.9999999' => '-2', '-0.5' => '-0.5'] as $input => $expected) {
    $check($number((string) $input)->toString() === $expected, "Printing $input must give $expected.");
}

foreach (['2.5' => [2, 3, 3], '-2.5' => [-3, -2, -3], '2.4' => [2, 3, 2], '-2.4' => [-3, -2, -2], '3' => [3, 3, 3], '-3' => [-3, -3, -3]] as $input => $expected) {
    $value = $number((string) $input);
    $check([$value->floor()->toInt(), $value->ceil()->toInt(), $value->round()->toInt()] === $expected, "floor, ceil and round of $input.");
}

$check($number('12.37')->roundTo($number('0.05'))->toString() === '12.35', 'Rounding to a step.');

foreach ([
    static fn () => $number('9999999999999999999'),
    static fn () => $number('999999999999999999')->multiply($number('999999999999999999')),
    static fn () => Rational::fromInt(PHP_INT_MIN),
    static fn () => Rational::fromInt(PHP_INT_MAX)->add(Rational::fromInt(1)),
] as $overflow) {
    try {
        $overflow();
        $check(false, 'An overflow must be refused, not turned into a float.');
    } catch (NumberOverflowException) {
        $check(true, '');
    }
}

$context = new EvaluationContext(
    ['LENGTH' => $number('25'), 'PANEL_WIDTH' => $number('2.5'), 'STEP' => $number('0.1'), 'ZERO' => $number('0')],
    ['posts' => 11, 'none' => 0]
);

foreach ([
    '3' => '3',
    'ceil(LENGTH / PANEL_WIDTH)' => '10',
    'line(posts) * 4' => '44',
    'line(none) * 4' => '0',
    // 3.0000000000000004 with floats, so ceil() would give 4.
    'ceil(STEP * 3 / STEP)' => '3',
    '1 + 2 * 3' => '7',
    '(1 + 2) * 3' => '9',
    '10 - 3 - 2' => '5',
    '24 / 4 / 2' => '3',
    '-3 + 5' => '2',
    '--3' => '3',
    '2 * -3' => '-6',
    'min(4, 2, 3)' => '2',
    'max(4, 2, 9)' => '9',
    'max(1, floor(LENGTH / 100))' => '1',
    'round(2.5)' => '3',
    " \tceil( 7/2 )\n" => '4',
    '7 / 2' => '3.5',
] as $source => $expected) {
    $actual = Formula::parse((string) $source)->evaluate($context)->toString();
    $check($actual === $expected, "Formula \"$source\" gives $actual, expected $expected.");
}

$formula = Formula::parse('LENGTH + line(posts) + LENGTH');
$check($formula->parameterPositions === ['LENGTH' => 0] && $formula->linePositions === ['posts' => 14], 'A formula must list its references with their first position.');

foreach ([
    ['', FormulaError::Empty, null],
    ["  \n", FormulaError::Empty, null],
    [str_repeat('1', Formula::MAX_LENGTH + 1), FormulaError::TooLong, null],
    ['1 ^ 2', FormulaError::UnexpectedCharacter, 2],
    ['2 × 3', FormulaError::UnexpectedCharacter, 2],
    ["1 + \xFF", FormulaError::UnexpectedCharacter, 4],
    ['1.', FormulaError::UnexpectedCharacter, 1],
    ['system("ls")', FormulaError::UnexpectedCharacter, 7],
    ['1 +', FormulaError::UnexpectedEnd, 3],
    ['(1 + 2', FormulaError::UnexpectedEnd, 6],
    ['1 + 2)', FormulaError::UnexpectedToken, 5],
    ['1 2', FormulaError::UnexpectedToken, 2],
    ['* 2', FormulaError::UnexpectedToken, 0],
    ['+2', FormulaError::UnexpectedToken, 0],
    ['1, 2', FormulaError::UnexpectedToken, 1],
    ['sqrt(4)', FormulaError::UnknownFunction, 0],
    ['1 + CEIL(4)', FormulaError::UnknownFunction, 4],
    ['ceil()', FormulaError::ArgumentCount, 0],
    ['ceil(1, 2)', FormulaError::ArgumentCount, 0],
    ['min(1)', FormulaError::ArgumentCount, 0],
    ['line()', FormulaError::LineCodeExpected, 5],
    ['line(3)', FormulaError::LineCodeExpected, 5],
    ['line(posts + 1)', FormulaError::UnexpectedToken, 11],
    ['99999999999999999999', FormulaError::NumberTooLarge, 0],
    ['1 + WIDTH', FormulaError::UnknownParameter, 4],
    ['line(gates)', FormulaError::UnknownLine, 5],
    ['1 / ZERO', FormulaError::DivisionByZero, 2],
    ['999999999999999999 * 999999999999999999', FormulaError::NumberTooLarge, null],
] as [$source, $error, $position]) {
    $label = substr($source, 0, 30);

    try {
        Formula::parse($source)->evaluate($context);
        $check(false, "Formula \"$label\" must be refused.");
    } catch (FormulaException $e) {
        $check($e->error === $error && $e->position === $position, "Formula \"$label\": got {$e->error->value} at " . var_export($e->position, true) . '.');
    }
}

// The deepest nesting that fits in the column must not exhaust the stack.
$deep = str_repeat('(', 499) . '1' . str_repeat(')', 499);
$check(Formula::parse($deep)->evaluate($context)->toInt() === 1, 'Deep nesting must be supported.');
