<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\CommandHandler;

use DrSoftFr\Module\KitBuilder\Application\Command\ImportKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Command\SaveKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelDataException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\MissingCatalogItemsException;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelFileNormalizer;
use DrSoftFr\Module\KitBuilder\Application\Service\CatalogMatcher;
use DrSoftFr\Module\KitBuilder\Application\Service\ModelIdTranslator;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;

/**
 * The imported model is saved like any new model: same checks, first revision.
 */
final class ImportKitModelCommandHandler
{
    public function __construct(
        private readonly KitModelFileNormalizer $normalizer,
        private readonly CatalogMatcher $matcher,
        private readonly ModelIdTranslator $translator,
        private readonly SaveKitModelCommandHandler $save
    ) {
    }

    /**
     * @throws InvalidModelDataException
     * @throws MissingCatalogItemsException
     * @throws MultistoreEnabledException
     * @throws InvalidModelException
     * @throws ModelChangedException
     * @throws ModelBusyException
     */
    public function __invoke(ImportKitModelCommand $command): KitModel
    {
        $file = $this->normalizer->denormalize($command->data);
        // Every ID of the model is described in the file, or the file is refused before the shop is read.
        $groups = array_column($file['attributeGroups'], null, 'id');
        $products = array_column($file['products'], null, 'id');
        $attributes = array_map(static fn (array $group): array => array_column($group['attributes'], 'id', 'id'), $groups);
        $combinations = array_map(static fn (array $product): array => array_column($product['combinations'], 'id', 'id'), $products);
        $this->translate($file['model'], [
            'groups' => array_column($groups, 'id', 'id'),
            'attributes' => $attributes,
            'products' => array_column($products, 'id', 'id'),
            'combinations' => $combinations,
        ]);

        $model = $this->translate($file['model'], $this->matcher->match($file['attributeGroups'], $file['products']));

        return ($this->save)(new SaveKitModelCommand($model, $command->employeeId, $command->creationKey));
    }

    /**
     * @param array{groups: array<int, int>, attributes: array<int, array<int, int>>, products: array<int, int>, combinations: array<int, array<int, int>>} $ids
     */
    private function translate(KitModel $model, array $ids): KitModel
    {
        $unknown = static fn (string $type, int $id): InvalidModelDataException => new InvalidModelDataException(
            'model',
            sprintf('the %s %d is not described in the file', $type, $id)
        );

        return $this->translator->translate(
            $model,
            static fn (int $id): int => $ids['groups'][$id] ?? throw $unknown('attribute group', $id),
            static fn (int $groupId, int $id): int => $ids['attributes'][$groupId][$id] ?? throw $unknown('attribute', $id),
            static fn (int $id): int => $ids['products'][$id] ?? throw $unknown('product', $id),
            static fn (int $productId, int $id): int => $ids['combinations'][$productId][$id] ?? throw $unknown('combination', $id)
        );
    }
}
