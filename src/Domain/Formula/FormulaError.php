<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula;

/**
 * Everything that can be wrong with a formula, when it is read or when it is computed.
 */
enum FormulaError: string
{
    case Empty = 'formula_empty';
    case TooLong = 'formula_too_long';
    case UnexpectedCharacter = 'formula_unexpected_character';
    case UnexpectedToken = 'formula_unexpected_token';
    case UnexpectedEnd = 'formula_unexpected_end';
    case UnknownFunction = 'formula_unknown_function';
    case ArgumentCount = 'formula_argument_count';
    case LineCodeExpected = 'formula_line_code_expected';
    case UnknownParameter = 'formula_unknown_parameter';
    case UnknownLine = 'formula_unknown_line';
    case DivisionByZero = 'formula_division_by_zero';
    case NumberTooLarge = 'formula_number_too_large';
}
