<?php

declare(strict_types=1);

/*
 * Save, duplicate and delete a kit model (specification §7.6, §9.1). Loaded by run.php.
 */

use DrSoftFr\Module\KitBuilder\Application\CommandHandler\DeleteKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\DuplicateKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\SaveKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\Command\DeleteKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Command\DuplicateKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Command\SaveKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelNormalizer;
use DrSoftFr\Module\KitBuilder\Application\Port\AttributeCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\MultistoreCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\ProductCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Service\ModelChecker;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\Service\ModelValidator;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\DeletedModel;

$normalizer = new KitModelNormalizer();
$data = require __DIR__ . '/../fixtures/model.php';

// Save command: an invalid model never reaches the repository.
$repository = new class() implements KitModelRepositoryInterface {
    public int $saves = 0;
    public ?KitModel $stored = null;
    public ?KitModel $lastSaved = null;
    /** @var int[] */
    public array $deleted = [];

    public function find(int $id): ?KitModel
    {
        return $this->stored;
    }

    public function delete(int $id): DeletedModel
    {
        $this->deleted[] = $id;

        return new DeletedModel($id, 'Deleted', 1);
    }

    public ?string $creationKey = null;

    public function save(KitModel $model, ?int $employeeId, ?string $creationKey = null): KitModel
    {
        $this->creationKey = $creationKey;
        ++$this->saves;
        $this->lastSaved = $model;

        return $model->savedAs(1, 1, 0);
    }
};
$multistore = new class() implements MultistoreCheckerInterface {
    public bool $enabled = false;

    public function isEnabled(): bool
    {
        return $this->enabled;
    }
};
$attributes = new class() implements AttributeCheckerInterface {
    /** @var array<int, int[]> */
    public array $existing = [1 => [11, 12], 2 => [21, 22], 5 => [51], 6 => [61, 62]];

    public function attributeIds(array $groupIds): array
    {
        return array_intersect_key($this->existing, array_flip($groupIds));
    }
};
$products = new class() implements ProductCheckerInterface {
    /** @var array<int, array{active: bool, combinationIds: int[]}> */
    public array $existing = [
        101 => ['active' => true, 'combinationIds' => []],
        102 => ['active' => true, 'combinationIds' => [6, 7]],
        200 => ['active' => true, 'combinationIds' => []],
    ];

    public function states(array $productIds): array
    {
        return array_intersect_key($this->existing, array_flip($productIds));
    }
};
$checker = new ModelChecker(new ModelValidator(), $attributes, $products);
$save = new SaveKitModelCommandHandler($repository, $checker, $multistore);
$check($save(new SaveKitModelCommand($normalizer->denormalize($data)))->id === 1 && $repository->saves === 1, 'A valid model is saved.');
$issues = [];

try {
    $save(new SaveKitModelCommand($normalizer->denormalize(['name' => ' ', 'lines' => []] + $data)));
} catch (InvalidModelException $e) {
    $issues = array_map(static fn ($issue): string => $issue->code, $e->issues);
}

$check($issues === ['missing_name', 'no_line'] && $repository->saves === 1, 'An invalid model is refused with all its problems.');

// The shop changed since the model was made: nothing is saved, and each missing item is named.
$issues = [];
$allAttributes = $attributes->existing;
$attributes->existing = [1 => [11], 5 => [51], 6 => [61, 62]];

try {
    $save(new SaveKitModelCommand($normalizer->denormalize($data)));
} catch (InvalidModelException $e) {
    $issues = array_map(static fn ($issue): array => [$issue->code, $issue->context], $e->issues);
}

$check(
    $issues === [['missing_attribute_group', ['option' => 2]], ['missing_attribute', ['option' => 1, 'attribute' => 12]]] && $repository->saves === 1,
    'A model that uses deleted attributes is refused.'
);
$attributes->existing = $allAttributes;

$found = static fn (array $model): array => array_map(
    static fn ($issue): array => [$issue->severity->value, $issue->code, $issue->context],
    $checker->check($normalizer->denormalize($model))
);
$allProducts = $products->existing;
$check($found($data) === [], 'Nothing to report when the shop has everything.');

// Attributes of the components: 51 belongs to another group, 62 is deleted.
$attributes->existing = [5 => [52], 6 => [51, 61]] + $allAttributes;
$check($found($data) === [
    ['error', 'component_attribute_not_found', ['line' => 'posts', 'component_group' => 5, 'attribute' => 51]],
    ['error', 'component_attribute_not_found', ['line' => 'posts', 'component_group' => 6, 'attribute' => 62]],
], 'A mapping that uses a missing component attribute is reported.');
unset($attributes->existing[5], $attributes->existing[6]);
$check(array_column(array_column($found($data), 2), 'attribute') === [51, 61, 62], 'A missing component group is reported for each value.');
$disabled = $data;
$disabled['lines'][1]['active'] = false;
$check($found($disabled) === [], 'The mapping of a disabled line is not checked.');
$attributes->existing = $allAttributes;

$products->existing = [102 => ['active' => true, 'combinationIds' => [6]]];
$twice = $data;
$twice['lines'][0]['resolver']['cells'][] = $twice['lines'][0]['resolver']['cells'][0];
$twice['lines'][0]['resolver']['cells'][2]['attributeIds'] = [2 => 22];
unset($twice['lines'][0]['resolver']['cells'][1]);
$twice['lines'][0]['resolver']['cells'] = array_values($twice['lines'][0]['resolver']['cells']);
$check($found($twice) === [
    ['error', 'component_not_found', ['line' => 'panels', 'product' => 101]],
    ['error', 'component_not_found', ['line' => 'posts', 'product' => 200]],
], 'A deleted product is reported once per line.');
$check($found($data)[1] === ['error', 'component_combination_not_found', ['line' => 'panels', 'product' => 102, 'combination' => 7]], 'A deleted combination is reported.');
$disabled = $data;
$disabled['lines'][1]['active'] = false;
$check(array_column(array_column($found($disabled), 2), 'line') === ['panels', 'panels'], 'The products of a disabled line are not checked.');
$products->existing = [200 => ['active' => false, 'combinationIds' => []]] + $allProducts;
$check($found($data) === [['warning', 'component_disabled', ['line' => 'posts', 'product' => 200]]], 'A disabled product is a warning.');
$save(new SaveKitModelCommand($normalizer->denormalize($data)));
$check($repository->saves === 2, 'A warning does not prevent the save.');
$save(new SaveKitModelCommand($normalizer->denormalize($data), 5, 'key'));
$check($repository->creationKey === 'key', 'The creation key reaches the repository.');
$products->existing = $allProducts;
$repository->saves = 1;

$multistore->enabled = true;
$refused = false;

try {
    $save(new SaveKitModelCommand($normalizer->denormalize($data)));
} catch (MultistoreEnabledException) {
    $refused = true;
}

$check($refused && $repository->saves === 1, 'Nothing is saved once multistore is enabled.');

// Duplicate and delete.
$duplicate = new DuplicateKitModelCommandHandler($repository, $save);
$delete = new DeleteKitModelCommandHandler($repository, $multistore);
$repository->stored = $normalizer->denormalize(['active' => false] + $data, 7, 4, 3);
$refusals = 0;

foreach ([static fn () => $duplicate(new DuplicateKitModelCommand(7, '(copy)')), static fn () => $delete(new DeleteKitModelCommand(7))] as $write) {
    try {
        $write();
    } catch (MultistoreEnabledException) {
        ++$refusals;
    }
}

$check($refusals === 2 && $repository->saves === 1 && $repository->deleted === [], 'Nothing is duplicated or deleted once multistore is enabled.');
$multistore->enabled = false;

$duplicate(new DuplicateKitModelCommand(7, '(copy)', 5));
$copy = $repository->lastSaved;
$check([$copy?->id, $copy?->revision, $copy?->lockVersion] === [null, 0, 0], 'A copy is a new model.');
$check(
    $normalizer->normalize($copy) === $normalizer->normalize($normalizer->denormalize(['name' => $data['name'] . ' (copy)', 'active' => false] + $data)),
    'A copy has the same rules, only its name differs.'
);

$repository->stored = $normalizer->denormalize(['name' => str_repeat('é', ModelValidator::MAX_LABEL_LENGTH)] + $data, 7, 4, 3);
$duplicate(new DuplicateKitModelCommand(7, '(copy)'));
$name = (string) $repository->lastSaved?->name;
$check(mb_strlen($name) === ModelValidator::MAX_LABEL_LENGTH && str_ends_with($name, 'é (copy)'), 'The name of a copy keeps its suffix and fits.');

$repository->stored = null;
$missing = false;

try {
    $duplicate(new DuplicateKitModelCommand(8, '(copy)'));
} catch (ModelNotFoundException) {
    $missing = true;
}

$check($missing && $repository->saves === 3, 'A model that does not exist cannot be duplicated.');
$delete(new DeleteKitModelCommand(7));
$check($repository->deleted === [7], 'The requested model is deleted.');
