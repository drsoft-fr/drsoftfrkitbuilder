<?php

declare(strict_types=1);

/*
 * JSON form of a kit model, and the save command (specification §7.6, §9.2). Loaded by run.php.
 */

use DrSoftFr\Module\KitBuilder\Application\Command\SaveKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\SaveKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelDataException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelNormalizer;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\Service\ModelValidator;

$normalizer = new KitModelNormalizer();
$data = require __DIR__ . '/../fixtures/model.php';

$check($normalizer->normalize($normalizer->denormalize($data)) === $data, 'A model must survive the round trip.');
$json = json_encode($data, JSON_THROW_ON_ERROR);
$check($normalizer->normalize($normalizer->denormalize(json_decode($json, true))) === $data, 'A model must survive JSON.');
$check((new ModelValidator())->validate($normalizer->denormalize($data)) === [], 'The example must be valid.');

// One wrong value at a time: the path tells where.
foreach ([
    'name' => [['name'], 12],
    'active' => [['active'], 1],
    'description' => [['description'], null],
    'options' => [['options'], ['a' => []]],
    'options.0' => [['options', 0], 'x'],
    'options.0.attributeGroupId' => [['options', 0, 'attributeGroupId'], '1'],
    'options.0.values.1.attributeId' => [['options', 0, 'values', 1, 'attributeId'], 0],
    'parameters.0.defaultValue' => [['parameters', 0, 'defaultValue'], '1,5'],
    'lines.0.resolver.type' => [['lines', 0, 'resolver', 'type'], 'other'],
    'lines.0.resolver.cells.0.attributeIds' => [['lines', 0, 'resolver', 'cells', 0, 'attributeIds'], ['x' => 1]],
    'lines.0.resolver.cells.0.productId' => [['lines', 0, 'resolver', 'cells', 0, 'productId'], 4294967296],
    'lines.1.condition' => [['lines', 1, 'condition'], 'x'],
    'lines.1.condition.groups.0.0' => [['lines', 1, 'condition', 'groups', 0, 0, 'attributeIds'], []],
    'lines.1.condition.groups.0.0.operator' => [['lines', 1, 'condition', 'groups', 0, 0, 'operator'], 'like'],
    'lines.1.mapping.0.type' => [['lines', 1, 'mapping', 0, 'type'], 'other'],
    'lines.1.mapping.1.attributeIds.21' => [['lines', 1, 'mapping', 1, 'attributeIds', 21], null],
    'settings' => [['settings', 'priceRoundingStep'], '0'],
    'settings.untrackedStockQuantity' => [['settings', 'untrackedStockQuantity'], -1],
] as $path => [$keys, $value]) {
    $changed = $data;
    $target = &$changed;

    foreach ($keys as $key) {
        $target = &$target[$key];
    }

    $target = $value;
    unset($target);
    $found = null;

    try {
        $normalizer->denormalize($changed);
    } catch (InvalidModelDataException $e) {
        $found = $e->path;
    }

    $check($found === $path, "Wrong value at $path: got " . var_export($found, true) . '.');
}

foreach ([null, 'x', [], ['name' => 'Only a name']] as $broken) {
    $refused = false;

    try {
        $normalizer->denormalize($broken);
    } catch (InvalidModelDataException) {
        $refused = true;
    }

    $check($refused, 'Data that is not a model must be refused.');
}

// Save command: an invalid model never reaches the repository.
$repository = new class() implements KitModelRepositoryInterface {
    public int $saves = 0;

    public function find(int $id): ?KitModel
    {
        return null;
    }

    public function save(KitModel $model, ?int $employeeId): KitModel
    {
        ++$this->saves;

        return $model->savedAs(1, 1, 0);
    }
};
$save = new SaveKitModelCommandHandler($repository, new ModelValidator());
$check($save(new SaveKitModelCommand($normalizer->denormalize($data)))->id === 1 && $repository->saves === 1, 'A valid model is saved.');
$issues = [];

try {
    $save(new SaveKitModelCommand($normalizer->denormalize(['name' => ' ', 'lines' => []] + $data)));
} catch (InvalidModelException $e) {
    $issues = array_map(static fn ($issue): string => $issue->code, $e->issues);
}

$check($issues === ['missing_name', 'no_line'] && $repository->saves === 1, 'An invalid model is refused with all its problems.');
