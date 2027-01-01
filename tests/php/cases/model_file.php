<?php

declare(strict_types=1);

/*
 * Export and import of a kit model (specification §9.6). Loaded by run.php.
 */

use DrSoftFr\Module\KitBuilder\Application\Command\ImportKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\ImportKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\SaveKitModelCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelDataException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\MissingCatalogItemsException;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelFileNormalizer;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelNormalizer;
use DrSoftFr\Module\KitBuilder\Application\Port\AttributeCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\CatalogReaderInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\MultistoreCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\ProductCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Service\CatalogMatcher;
use DrSoftFr\Module\KitBuilder\Application\Service\ModelChecker;
use DrSoftFr\Module\KitBuilder\Application\Service\ModelExporter;
use DrSoftFr\Module\KitBuilder\Application\Service\ModelIdTranslator;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\Service\ModelValidator;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\DeletedModel;

$data = require __DIR__ . '/../fixtures/model.php';
// A disabled line has IDs too: with those of another shop, it would be wrong once enabled.
$data['lines'][2]['resolver'] = ['type' => 'fixed', 'productId' => 300, 'combinationId' => null];

/**
 * A shop in memory: what the export reads, and what the save checks.
 */
final class FakeShop implements CatalogReaderInterface, AttributeCheckerInterface, ProductCheckerInterface, MultistoreCheckerInterface, KitModelRepositoryInterface
{
    public ?KitModel $saved = null;
    public ?string $creationKey = null;

    public function __construct(public array $groups, public array $products)
    {
    }

    public function attributeGroups(): array
    {
        return $this->groups;
    }

    public function products(array $ids): array
    {
        return array_values(array_filter($this->products, static fn (array $product): bool => in_array($product['id'], $ids, true)));
    }

    public function findProducts(array $references, array $names): array
    {
        return $this->products;
    }

    public function attributeIds(array $groupIds): array
    {
        return array_map(static fn (array $group): array => array_column($group['attributes'], 'id'), array_column($this->groups, null, 'id'));
    }

    public function states(array $productIds): array
    {
        return array_map(
            static fn (array $product): array => ['active' => true, 'combinationIds' => array_column($product['combinations'], 'id')],
            array_column($this->products, null, 'id')
        );
    }

    public function isEnabled(): bool
    {
        return false;
    }

    public function find(int $id): ?KitModel
    {
        return null;
    }

    public function delete(int $id): DeletedModel
    {
        throw new LogicException();
    }

    public function save(KitModel $model, ?int $employeeId, ?string $creationKey = null): KitModel
    {
        $this->saved = $model;
        $this->creationKey = $creationKey;

        return $model->savedAs(1, 1, 0);
    }
}

// The same catalog in two shops: every ID of the second one is different, and its default language too.
$shop = static function (int $shift, bool $english = false): FakeShop {
    $item = static fn (int $id, string $french, string $en): array => [
        'id' => $id + $shift,
        'names' => $english ? ['en' => $en, 'fr' => $french] : ['fr' => $french, 'en' => $en],
    ];
    $group = static fn (array $item, array $attributes): array => $item + ['attributes' => $attributes];
    $product = static fn (array $item, string $reference, array $combinations = []): array => $item + [
        'reference' => $reference,
        'combinations' => array_map(static fn (int $id, array $attributeIds): array => [
            'id' => $id + $shift,
            'attributeIds' => array_map(static fn (int $attributeId): int => $attributeId + $shift, $attributeIds),
        ], array_keys($combinations), $combinations),
    ];

    return new FakeShop([
        $group($item(1, 'Couleur', 'Colour'), [$item(11, 'Gris', 'Grey'), $item(12, 'Vert', 'Green'), $item(13, 'Blanc', 'White')]),
        $group($item(2, 'Hauteur', 'Height'), [$item(21, '1.23 m', '1.23 m'), $item(22, '1.53 m', '1.53 m')]),
        $group($item(5, 'Finition', 'Finish'), [$item(51, 'Galva', 'Galvanised')]),
        $group($item(6, 'Taille', 'Size'), [$item(61, 'S', 'S'), $item(62, 'M', 'M')]),
        $group($item(9, 'Autre', 'Other'), [$item(91, 'Gris', 'Grey')]),
    ], [
        $product($item(101, 'Panneau', 'Panel'), 'PAN-123'),
        $product($item(102, 'Panneau', 'Panel'), 'PAN-153', [6 => [11, 51], 7 => [12, 51]]),
        $product($item(200, 'Poteau', 'Post'), ''),
        $product($item(300, 'Cache', 'Cap'), 'CAP'),
    ]);
};

$models = new KitModelNormalizer();
$files = new KitModelFileNormalizer($models);
$translator = new ModelIdTranslator();
$model = $models->denormalize($data, 7, 4, 3);
// As the browser receives it, then sends it back.
$export = static fn (FakeShop $from, KitModel $model): array => json_decode(
    (string) json_encode((new ModelExporter($files, $translator, $from))->export($model)),
    true
);
$import = static function (FakeShop $to, mixed $file) use ($files, $translator): KitModel {
    $save = new SaveKitModelCommandHandler($to, new ModelChecker(new ModelValidator(), $to, $to), $to);

    return (new ImportKitModelCommandHandler($files, new CatalogMatcher($to), $translator, $save))(new ImportKitModelCommand($file, 5, 'key'));
};
/** @return string[] */
$problems = static function (callable $action): array {
    try {
        $action();
    } catch (MissingCatalogItemsException $e) {
        return array_map(static fn (array $item): string => implode('|', [$item['type'], $item['name'], $item['parent'], $item['ambiguous'] ? 'several' : 'none']), $e->items);
    }

    return [];
};

// Same shop.
$home = $shop(0);
$file = $export($home, $model);
$import($home, $file);
$check($models->normalize($home->saved) === $data, 'A model imported in its own shop must be identical.');
$check([$home->saved->id, $home->saved->lockVersion, $home->creationKey] === [null, 0, 'key'], 'An import makes a new model.');

// The file describes what the model uses, and nothing else.
$check(array_column($file['attributeGroups'], 'id') === [1, 2, 5, 6], 'Groups of the file.');
$check(array_column($file['attributeGroups'][0]['attributes'], 'id') === [11, 12], 'Attributes of the file.');
$check(array_column($file['products'], 'id') === [101, 102, 200, 300], 'Products of the file, disabled lines included.');
$check(array_column($file['products'][1]['combinations'], 'id') === [7], 'Combinations of the file.');

// Another shop. Shift of 1: an ID of the file is often the ID of something else there.
foreach ([1, 1000] as $shift) {
    $away = $shop($shift, true);
    $import($away, $file);
    $moved = $models->normalize($away->saved);
    $check($moved['options'][0]['attributeGroupId'] === 2 + $shift && $moved['options'][0]['defaultAttributeId'] === 22 + $shift, 'IDs of the options.');
    $check($moved['lines'][0]['resolver'] === ['type' => 'table', 'attributeGroupIds' => [2 + $shift], 'cells' => [
        ['attributeIds' => [2 + $shift => 21 + $shift], 'productId' => 101 + $shift, 'combinationId' => null],
        ['attributeIds' => [2 + $shift => 22 + $shift], 'productId' => 102 + $shift, 'combinationId' => 7 + $shift],
    ]], 'IDs of a table.');
    $check($moved['lines'][1]['mapping'][1] === [
        'componentGroupId' => 6 + $shift, 'type' => 'option', 'optionGroupId' => 2 + $shift, 'attributeIds' => [21 + $shift => 61 + $shift, 22 + $shift => 62 + $shift],
    ], 'IDs of a mapping.');
    $check($moved['lines'][2]['resolver']['productId'] === 300 + $shift, 'IDs of a disabled line.');
    $check($moved['settings']['referencePattern'] === sprintf('{product.reference}-{option:%d}-{option:%d}', 1 + $shift, 2 + $shift), 'IDs of the reference pattern.');
    // Back home, everything must be as before: no ID was forgotten.
    $import($home, $export($away, $away->saved));
    $check($models->normalize($home->saved) === $data, 'A model that comes back must be identical.');
}

// Missing items: all of them at once, without the consequences of the first ones.
$poor = $shop(1000);
array_pop($poor->groups[0]['attributes']);
array_pop($poor->groups[0]['attributes']);
unset($poor->groups[3], $poor->products[0]);
$check($problems(static fn () => $import($poor, $file)) === [
    'attribute|Vert|Couleur|none', 'group|Taille||none', 'product|Panneau|PAN-123|none',
], 'Missing items must all be reported.');
$check(null === $poor->saved, 'Nothing is saved when an item is missing.');
$poor = $shop(1000);
array_pop($poor->products[1]['combinations']);
$check($problems(static fn () => $import($poor, $file)) === ['combination|Vert, Galva|Panneau|none'], 'A missing combination is named by its attributes.');

// A reference decides alone: another product with the same name is not a replacement.
$poor = $shop(1000);
$poor->products[3]['reference'] = 'CAP-2';
$check($problems(static fn () => $import($poor, $file)) === ['product|Cache|CAP|none'], 'A product with another reference is another product.');

// Doubts. In its own shop, the exported item itself is chosen.
$double = static function (FakeShop $shop): FakeShop {
    $shop->groups[] = ['id' => 7000] + $shop->groups[2];
    $shop->products[] = ['id' => 7001] + $shop->products[3];
    $shop->products[] = ['id' => 7002, 'names' => ['fr' => ' poteau ']] + $shop->products[2];

    return $shop;
};
$check($problems(static fn () => $import($double($shop(1000)), $file)) === [
    'group|Finition||several', 'product|Poteau||several', 'product|Cache|CAP|several',
], 'Several matches must be reported, never guessed.');
$twins = $double($shop(0));
$import($twins, $file);
$check($models->normalize($twins->saved) === $data, 'In its own shop, the item itself is chosen among its twins.');

// Two items of the file, only one in the shop: their rules would be mixed.
$merged = $file;
$merged['attributeGroups'][0]['attributes'][1]['names'] = $merged['attributeGroups'][0]['attributes'][0]['names'];
$check($problems(static fn () => $import($shop(1000), $merged)) === ['attribute|Gris|Couleur|several', 'attribute|Gris|Couleur|several'], 'Two items must not become the same one.');

// Languages: the default one of the shop decides; without any in common, nothing is found.
$away = $shop(1000, true);
$away->groups[0]['names']['fr'] = 'Teinte';
$import($away, $file);
$check(null !== $away->saved, 'The other languages do not matter.');
$away->groups[0]['names'] = ['de' => 'Couleur'];
$check($problems(static fn () => $import($away, $file)) === ['group|Couleur||none'], 'Names are never compared between two languages.');

// Export of a model whose items were deleted.
$poor = $shop(0);
array_pop($poor->products[1]['combinations']);
unset($poor->products[3], $poor->groups[3], $poor->groups[0]['attributes'][1]);
$check($problems(static fn () => $export($poor, $model)) === [
    'product|#300||none', 'combination|#7|#102|none', 'group|#6||none', 'attribute|#12|#1|none',
], 'A file that could not be imported is not made.');

// The same attribute under two groups, in rules of a disabled line that nothing checks. The order of the
// rules does not matter: the wrong one is always reported.
$mixed = $data;
$mixed['lines'][2]['condition'] = ['groups' => [[['attributeGroupId' => 2, 'operator' => 'equals', 'attributeIds' => [11]]]]];
$check($problems(static fn () => $export($shop(0), $models->denormalize($mixed))) === ['attribute|#11|#2|none'], 'An attribute under the wrong group is reported.');
$mixed['lines'] = array_reverse($mixed['lines']);
$check($problems(static fn () => $export($shop(0), $models->denormalize($mixed))) === ['attribute|#11|#2|none'], 'The order of the rules does not matter.');

// Names made of digits are texts: 1.50 and 1.5 are not the same name.
$itself = $shop(0);
$itself->groups[1]['attributes'][] = ['id' => 7003] + $itself->groups[1]['attributes'][0];
$renamed = $file;
$itself->groups[1]['attributes'][0]['names']['en'] = '1.50';
$renamed['attributeGroups'][1]['attributes'][0]['names']['en'] = '1.5';
$check($problems(static fn () => $import($itself, $renamed)) === ['attribute|1.23 m|Hauteur|several'], 'An item whose name changed is not taken for the exported one.');

// Files that were not made by the export, or were changed: refused, with the place.
foreach ([
    'format' => static fn (array $file): array => ['format' => 'other'] + $file,
    'version' => static fn (array $file): array => ['version' => 2] + $file,
    'products' => static function (array $file): array {
        unset($file['products']);

        return $file;
    },
    'other' => static fn (array $file): array => $file + ['other' => 1],
    'model.lines' => static fn (array $file): array => ['model' => ['lines' => 'x'] + $file['model']] + $file,
    'attributeGroups' => static fn (array $file): array => ['attributeGroups' => [$file['attributeGroups'][0], ...$file['attributeGroups']]] + $file,
    'attributeGroups.0.names.fr' => static function (array $file): array {
        $file['attributeGroups'][0]['names']['fr'] = 1;

        return $file;
    },
    'products.1.combinations.0.attributeIds' => static function (array $file): array {
        $file['products'][1]['combinations'][0]['attributeIds'] = [999];

        return $file;
    },
    'model' => static function (array $file): array {
        array_pop($file['products']);

        return $file;
    },
    '' => static fn (array $file): mixed => null,
] as $path => $change) {
    $found = null;

    try {
        $import($home, $change($file));
    } catch (InvalidModelDataException $e) {
        $found = $e->path;
    }

    $check($found === $path, "A changed file must be refused at \"$path\", found: " . var_export($found, true));
}

// The rules are checked like those of the editor; the problems come with the model they are about.
$wrong = $file;
$wrong['model']['name'] = '';
$found = null;

try {
    $import($home, $wrong);
} catch (InvalidModelException $e) {
    $found = [$e->issues[0]->code, $e->model->name];
}

$check($found === ['missing_name', ''], 'A model with errors is not imported.');
