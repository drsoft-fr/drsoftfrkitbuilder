<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Presenter;

use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelNormalizer;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Formula\FormulaError;
use DrSoftFr\Module\KitBuilder\Domain\Service\OptionSetGenerator;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\IssueCode;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine\AttributeRepository;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\Doctrine\ProductRepository;
use drsoftfrkitbuilder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Data and texts of the model editor.
 */
final class ModelEditorPresenter
{
    /**
     * Texts of the Vue application. A test compares this list with the texts it uses.
     */
    public const TEXTS = [
        '%value% (not in the kit)',
        '%value% (not in the products)',
        'A product of this line could not be read: this choice cannot be checked.',
        'Active',
        'Add a line',
        'Add a parameter',
        'Add a value',
        'Add all the values',
        'Add an exclusion',
        'Add an option',
        'Add the options in the Options tab first.',
        'Add the parameters in the Parameters tab first.',
        'Always',
        'Always the same product',
        'Always the same value',
        'An exclusion removes combinations that are not sold, such as a colour that does not exist in one size.',
        'and',
        'And: add a test',
        'Attributes of the combination',
        'Back to the list',
        'By an option of the kit',
        'By the option %option%',
        'By the options of the kit',
        'Cancel',
        'Choose a line',
        'Choose a parameter',
        'Choose a product',
        'Choose a value',
        'Choose a value for each test.',
        'Choose another product',
        'Code',
        'Code used in the formulas',
        'Combination',
        'Combinations before exclusions: %count% (%max% at most).',
        'Combinations that this exclusion removes: %count% of %total%.',
        'Combinations that use this line, before exclusions: %count% of %total%.',
        'Combinations to sell: %count% of %total%.',
        'Comparison',
        'Copy to the empty rows',
        'Decimal number, for example 2.5.',
        'Default',
        'Default value',
        'Delete',
        'Description',
        'disabled',
        'Divided by',
        'Every kit value has a match.',
        'Every row has a product.',
        'Example with the default values: %reference%',
        'Exclusion %exclusion%',
        'Exclusions',
        'Exclusions that will be deleted, because they would remove no combination, or all of them: %exclusions%.',
        'Exclusions that will lose a test or a value: %exclusions%.',
        'Fixed number',
        'Found by its attributes (below)',
        'Free formula',
        'From the quantity of another line',
        'Give the kit product the largest dimensions of its components',
        'How the quantity is computed',
        'Insert:',
        'is',
        'is not',
        'is one of',
        'Kit quantity when no component tracks its stock',
        'Kit values for which a product has no combination: %values%.',
        'Kit values without a match: %empty% of %count%. A match can be missing only when the kit does not need this line in that case.',
        'Label',
        'Leave the pattern empty to keep the references as they are.',
        'Line',
        'Line %line%',
        'Lines',
        'Lines that every combination will use, because their condition will always be true: %lines%.',
        'Lines that will be disabled, because their condition can no longer be true: %lines%.',
        'Lines whose condition will lose a test or a value: %lines%.',
        'Lines: %lines%.',
        'List the components on the delivery slip',
        'Matching values that will be removed: %count%.',
        'Model %id%, revision %revision%',
        'Move down',
        'Move up',
        'Multiplied by',
        'Name',
        'Name of the new line',
        'New kit model',
        'No combination uses this line: its condition is never true.',
        'No line yet. A line is a component of the kit, such as the posts, with its quantity.',
        'No parameter yet. A parameter is a number that each kit can change, such as a length.',
        'No product yet: the quantity is computed, but a kit that needs this line cannot be published.',
        'No result',
        'No rounding',
        'No value',
        'Not chosen',
        'Numbers, + - * / and parentheses, codes of the parameters, line(code) for the quantity of another line, and the functions ceil, floor, round, min, max.',
        'Once signed in, open this kit model in the new tab, or the page that creates one if it was never saved: this page can then save again.',
        'Only if…',
        'Only the first %count% products are shown: type more letters.',
        'Option of the kit',
        'Options',
        'Options that change the product',
        'or',
        'Or: add another case',
        'Parameter',
        'Parameter %code%',
        'Parameter ÷ parameter, rounded up',
        'Parameters',
        'Plus',
        'Positive decimal number, for example 0.05.',
        'Product',
        'Product reference',
        'Products that do not have this value: %products%.',
        'Quantity',
        'Reference pattern',
        'Remove',
        'Remove the product',
        'Remove these choices?',
        'Rounding of the kit price (tax excluded)',
        'Rounding step',
        'Rows without product: %empty% of %count%. A row can stay empty only when the kit does not need this line in that case.',
        'Same value as the kit',
        'Save',
        'Searching…',
        'Settings',
        'Sign in again in a new tab',
        'Table rows whose product will be removed: %count%.',
        'The combinations of the product could not be read: choose the product again.',
        'The exclusions leave no combination to sell.',
        'The kit has no option for this attribute and a product has several values: without a choice, its combination may not be found.',
        'The products of this line do not use this attribute.',
        'The search failed: try again.',
        'The server did not answer as expected and nothing confirms the save. Keep this page open: your changes are still here. Try to save again, or sign in again if your session has expired.',
        'These options give %count% rows, and this page shows %max% at most: untick an option.',
        'This choice is not used: the combinations of this line are imposed.',
        'This exclusion removes no combination.',
        'Tick at least one option.',
        'To a step',
        'To the cent',
        'Type a name, a reference or an ID.',
        'Unit',
        'Unsaved changes',
        'Update the kits by the scheduled task (cron) when a component changes',
        'Value',
        'Value of the kit',
        'Value of the product',
        'Values are in the order shown here; the code is used in the references.',
        'When the kit needs this line',
        'Whole number, 0 or more.',
        'You can view this kit model, but not change it.',
        'Your session is active again: you can save.',
    ];

    public function __construct(
        private readonly KitModelNormalizer $normalizer,
        private readonly AttributeRepository $attributes,
        private readonly ProductRepository $products,
        private readonly TranslatorInterface $translator
    ) {
    }

    /**
     * Everything the page needs, except its URLs and permissions.
     *
     * @return array<string, mixed>
     */
    public function page(KitModel $model, int $languageId): array
    {
        $texts = [];

        foreach (self::TEXTS as $text) {
            $texts[$text] = $this->translate($text);
        }

        return $this->model($model) + [
            'groups' => $this->attributes->groups($languageId),
            'products' => $this->products->details($this->productIds($model), $languageId),
            'maxCombinations' => OptionSetGenerator::MAX_OPTION_SETS,
            'searchLimit' => ProductRepository::SEARCH_LIMIT,
            'texts' => $texts,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function model(KitModel $model): array
    {
        return [
            'id' => $model->id,
            'revision' => $model->revision,
            'lockVersion' => $model->lockVersion,
            'model' => $this->normalizer->normalize($model),
        ];
    }

    /**
     * @param Issue[] $issues
     *
     * @return array<int, array{severity: string, tab: string, line: string|null, exclusion: int|null, place: string, message: string}>
     */
    public function issues(array $issues, KitModel $model, int $languageId): array
    {
        $lines = [];

        foreach ($model->lines as $line) {
            $lines[$line->code] = '' === trim($line->label) ? $line->code : $line->label;
        }

        $options = [];
        $values = [];

        // The names are read only when a problem shows one: the editor asks at each pause in the typing.
        $named = array_filter(
            $issues,
            static fn (Issue $issue): bool => isset($issue->context['option']) || isset($issue->context['attribute'])
        );

        foreach ([] === $named ? [] : $this->attributes->groups($languageId) as $group) {
            $options[$group['id']] = $group['name'];

            foreach ($group['attributes'] as $attribute) {
                $values[$attribute['id']] = $attribute['name'];
            }
        }

        return array_map(function (Issue $issue) use ($options, $values, $lines): array {
            $context = $issue->context;
            $lineCode = isset($context['line']) ? (string) $context['line'] : null;

            if (null !== $lineCode) {
                $context['line'] = $lines[$lineCode] ?? $lineCode;
            }

            if (isset($context['option'])) {
                $context['option'] = $options[$context['option']] ?? '#' . $context['option'];
            }

            if (isset($context['component_group'])) {
                $context['component_group'] = $options[$context['component_group']] ?? '#' . $context['component_group'];
            }

            if (isset($context['attribute'])) {
                $context['attribute'] = $values[$context['attribute']] ?? '#' . $context['attribute'];
            }

            if (isset($context['position'])) {
                // From 0 in the domain, from 1 for a person.
                $context['position'] = (int) $context['position'] + 1;
            }

            $parameters = [];

            foreach ($context as $name => $value) {
                $parameters['%' . $name . '%'] = (string) $value;
            }

            [$tab, $place] = $this->place($issue->code, $context);
            $message = self::message($issue->code, 'options' === $tab);

            return [
                'severity' => $issue->severity->value,
                'tab' => $tab,
                'line' => $lineCode,
                'exclusion' => $issue->context['exclusion'] ?? null,
                'place' => null === $place ? '' : $this->translate($place, $parameters),
                'message' => null === $message ? $issue->message : $this->translate($message, $parameters),
            ];
        }, array_values($issues));
    }

    /**
     * @param bool $ofValue The code of an option value follows other rules than the other codes
     *
     * @return string|null Null for a problem that a model alone cannot have
     */
    public static function message(string $code, bool $ofValue = false): ?string
    {
        return match ($code) {
            IssueCode::MissingName->value => 'The model has no name.',
            IssueCode::TextTooLong->value => 'A text is longer than %max% characters.',
            IssueCode::InvalidNumber->value => 'This number is too large, or has more than 6 decimals.',
            IssueCode::NoOption->value => 'Add at least one option.',
            IssueCode::DuplicateOption->value => 'This option is used twice.',
            IssueCode::OptionWithoutValue->value => 'Add at least one value.',
            IssueCode::DuplicateOptionValue->value => 'This value is used twice.',
            IssueCode::InvalidCode->value => $ofValue
                ? 'The code "%code%" is not valid: use 1 to 32 letters without accent, digits or the characters _ . -'
                : 'The code "%code%" is not valid: use 1 to 64 letters without accent, digits or _, and no digit first.',
            IssueCode::ReservedCode->value => '"%parameter%" is the name of a function: choose another code.',
            IssueCode::DuplicateCode->value => 'The code "%code%" is used twice (upper and lower case count as the same).',
            IssueCode::InvalidDefaultValue->value => 'Choose one of the values as the default.',
            IssueCode::TooManyOptionSets->value => 'The options give more than %max% combinations.',
            IssueCode::EverythingExcluded->value => 'The exclusions leave no combination to sell.',
            IssueCode::NoLine->value => 'The model needs at least one active line.',
            IssueCode::DisabledLineReferenced->value => 'The formula reads the disabled line "%referenced_line%".',
            IssueCode::CircularReference->value => 'These lines read each other in a loop: %path%.',
            IssueCode::EmptyCondition->value => 'A condition has no test.',
            IssueCode::UnknownOption->value => 'The option "%option%" is used here, but the model does not have it.',
            IssueCode::UnknownOptionValue->value => 'The value "%attribute%" is used here, but the option "%option%" does not have it.',
            IssueCode::EmptyTable->value => 'The component table is empty.',
            IssueCode::InvalidTableCell->value => 'A cell of the component table does not match the options of the table.',
            IssueCode::DuplicateTableCell->value => 'A cell of the component table is given twice.',
            IssueCode::DuplicateMapping->value => 'Two mapping rules give the same component attribute.',
            IssueCode::UnknownReferenceToken->value => 'The reference pattern contains {%token%}, which the model does not have.',
            IssueCode::InvalidReferencePattern->value => 'A reference cannot contain any of these characters: < > ; = { }',
            IssueCode::MissingAttributeGroup->value => 'This attribute group no longer exists in the shop: delete the option.',
            IssueCode::MissingAttribute->value => 'This value no longer exists in the shop: delete it.',
            IssueCode::ComponentNotFound->value => 'The product #%product% no longer exists in the shop: choose another one.',
            IssueCode::ComponentCombinationNotFound->value => 'The combination #%combination% of the product #%product% no longer exists in the shop: choose another one.',
            IssueCode::ComponentAttributeNotFound->value => 'The value "%attribute%" does not exist in the shop for the attribute "%component_group%": change this choice.',
            IssueCode::ComponentDisabled->value => 'The product #%product% is disabled in the shop: a kit that needs it cannot be published.',
            FormulaError::Empty->value => 'The quantity is missing or incomplete.',
            FormulaError::TooLong->value => 'The formula is too long.',
            FormulaError::UnexpectedCharacter->value,
            FormulaError::UnexpectedToken->value => 'The formula is not valid at character %position%.',
            FormulaError::UnexpectedEnd->value => 'The formula is incomplete.',
            FormulaError::UnknownFunction->value => 'The formula calls an unknown function at character %position%.',
            FormulaError::ArgumentCount->value => 'A function of the formula does not have the right number of values (character %position%).',
            FormulaError::LineCodeExpected->value => 'line() needs the code of a line (character %position%).',
            FormulaError::UnknownParameter->value => 'The formula reads the parameter "%parameter%", which the model does not have.',
            FormulaError::UnknownLine->value => 'The formula reads the line "%referenced_line%", which the model does not have.',
            FormulaError::DivisionByZero->value => 'The formula divides by zero.',
            FormulaError::NumberTooLarge->value => 'A number of the formula is too large.',
            default => null,
        };
    }

    /**
     * @return int[]
     */
    private function productIds(KitModel $model): array
    {
        $ids = [];

        foreach ($model->lines as $line) {
            foreach ($line->resolver->targets() as $target) {
                $ids[$target->productId] = $target->productId;
            }
        }

        return array_values($ids);
    }

    /**
     * @param array<string, string|int> $context
     *
     * @return array{string, string|null} Tab of the editor, and text that names the place in this tab
     */
    private function place(string $code, array $context): array
    {
        return match (true) {
            isset($context['line']) => ['lines', 'Line %line%'],
            isset($context['exclusion']) => ['exclusions', 'Exclusion %exclusion%'],
            isset($context['parameter']) => ['parameters', 'Parameter %parameter%'],
            isset($context['option'], $context['attribute']) => ['options', '%option%, %attribute%'],
            isset($context['option']) => ['options', '%option%'],
            IssueCode::MissingName->value === $code, in_array($context['field'] ?? '', ['name', 'description'], true) => ['general', null],
            IssueCode::NoLine->value === $code => ['lines', null],
            IssueCode::EverythingExcluded->value === $code => ['exclusions', null],
            'price_rounding' === ($context['field'] ?? '') => ['settings', 'Rounding step'],
            'untracked_stock_quantity' === ($context['field'] ?? '') => ['settings', 'Kit quantity when no component tracks its stock'],
            isset($context['token']), IssueCode::InvalidReferencePattern->value === $code => ['settings', 'Reference pattern'],
            default => ['options', null],
        };
    }

    /**
     * @param array<string, string> $parameters
     */
    private function translate(string $message, array $parameters = []): string
    {
        return $this->translator->trans($message, $parameters, drsoftfrkitbuilder::TRANSLATION_DOMAIN);
    }
}
