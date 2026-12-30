<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue;

/**
 * Codes of the problems found in a model or in a kit. Formula problems use the codes of
 * Formula\FormulaError. The back office translates messages by code.
 */
enum IssueCode: string
{
    // Structure of a model.
    case MissingName = 'missing_name';
    case TextTooLong = 'text_too_long';
    case InvalidNumber = 'invalid_number';
    case NoOption = 'no_option';
    case DuplicateOption = 'duplicate_option';
    case OptionWithoutValue = 'option_without_value';
    case DuplicateOptionValue = 'duplicate_option_value';
    case InvalidCode = 'invalid_code';
    case ReservedCode = 'reserved_code';
    case DuplicateCode = 'duplicate_code';
    case InvalidDefaultValue = 'invalid_default_value';
    case TooManyOptionSets = 'too_many_option_sets';
    case EverythingExcluded = 'everything_excluded';
    case NoLine = 'no_line';
    case DisabledLineReferenced = 'disabled_line_referenced';
    case CircularReference = 'circular_reference';
    case EmptyCondition = 'empty_condition';
    case UnknownOption = 'unknown_option';
    case UnknownOptionValue = 'unknown_option_value';
    case EmptyTable = 'empty_table';
    case InvalidTableCell = 'invalid_table_cell';
    case DuplicateTableCell = 'duplicate_table_cell';
    case DuplicateMapping = 'duplicate_mapping';
    case UnknownReferenceToken = 'unknown_reference_token';
    case InvalidReferencePattern = 'invalid_reference_pattern';

    // Model compared with the shop, when it is saved. The last three are also checked per option set.
    case MissingAttributeGroup = 'missing_attribute_group';
    case MissingAttribute = 'missing_attribute';
    case ComponentNotFound = 'component_not_found';
    case ComponentDisabled = 'component_disabled';
    case ComponentCombinationNotFound = 'component_combination_not_found';
    case ComponentAttributeNotFound = 'component_attribute_not_found';

    // One option set of a kit.
    case QuantityNotWhole = 'quantity_not_whole';
    case QuantityNegative = 'quantity_negative';
    case QuantityTooLarge = 'quantity_too_large';
    case PlaceholderLine = 'placeholder_line';
    case EmptyTableCell = 'empty_table_cell';
    case MappingValueMissing = 'mapping_value_missing';
    case NoMatchingCombination = 'no_matching_combination';
    case SeveralMatchingCombinations = 'several_matching_combinations';
    case ComponentIsKit = 'component_is_kit';
    case EmptyComposition = 'empty_composition';
    case NegativePrice = 'negative_price';
    case NegativeWeight = 'negative_weight';
    case AmountTooLarge = 'amount_too_large';
    case ReferenceTooLong = 'reference_too_long';
    case DuplicateReference = 'duplicate_reference';
    case DifferentTaxRule = 'different_tax_rule';

    // The kit as a whole.
    case UnknownKitParameter = 'unknown_kit_parameter';
    case ZeroParameter = 'zero_parameter';
}
