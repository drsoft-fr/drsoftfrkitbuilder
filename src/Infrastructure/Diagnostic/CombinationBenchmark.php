<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Diagnostic;

use AttributeGroup;
use Configuration;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\Command\GenerateProductCombinationsCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\Command\UpdateCombinationCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\ValueObject\CombinationId;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\AddProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\DeleteProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductId;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductType;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use ProductAttribute;
use Throwable;

/**
 * Measures how long the core needs to create and update N combinations (roadmap phase 1).
 *
 * Everything is temporary: an attribute group with N values, a disabled product with N combinations.
 * Both are deleted at the end, even when a step fails. It runs only in debug mode (see the controller).
 */
final class CombinationBenchmark
{
    public const DEFAULT_COMBINATIONS = 300;
    public const MAX_COMBINATIONS = 1000;

    public function __construct(
        private readonly CommandBusInterface $commandBus
    ) {
    }

    /**
     * @return array{combinations: int, steps: array<string, float>, peak_memory_mb: float, error: string|null}
     */
    public function run(int $combinations, int $shopId): array
    {
        $combinations = max(1, min(self::MAX_COMBINATIONS, $combinations));
        $languageId = (int) Configuration::get('PS_LANG_DEFAULT');
        $shopConstraint = ShopConstraint::shop($shopId);
        $label = 'drsoftfrkitbuilder benchmark ' . date('YmdHis');
        $steps = [];
        $error = null;
        $group = null;
        $productId = null;

        // memory_reset_peak_usage() needs PHP 8.2: the peak below includes the request so far.

        try {
            $start = hrtime(true);
            $group = new AttributeGroup();
            $group->name = [$languageId => $label];
            $group->public_name = [$languageId => $label];
            $group->group_type = 'select';
            $group->is_color_group = false;
            $group->add();

            $attributeIds = [];

            for ($i = 1; $i <= $combinations; ++$i) {
                $attribute = new ProductAttribute();
                $attribute->id_attribute_group = (int) $group->id;
                $attribute->name = [$languageId => 'Value ' . $i];
                $attribute->add();
                $attributeIds[] = (int) $attribute->id;
            }
            $steps['setup_attributes'] = $this->elapsed($start);

            $start = hrtime(true);
            /** @var ProductId $product */
            $product = $this->commandBus->handle(
                new AddProductCommand(ProductType::TYPE_COMBINATIONS, $shopId, [$languageId => $label])
            );
            $productId = $product->getValue();
            $steps['create_product'] = $this->elapsed($start);

            $start = hrtime(true);
            /** @var CombinationId[] $combinationIds */
            $combinationIds = $this->commandBus->handle(
                new GenerateProductCombinationsCommand($productId, [(int) $group->id => $attributeIds], $shopConstraint)
            );
            $steps['generate_combinations'] = $this->elapsed($start);

            $start = hrtime(true);
            foreach ($combinationIds as $index => $combinationId) {
                $command = new UpdateCombinationCommand($combinationId->getValue(), $shopConstraint);
                $command
                    ->setImpactOnPrice(sprintf('%.6F', 10 + $index / 100))
                    ->setImpactOnWeight(sprintf('%.6F', 1 + $index / 1000))
                    ->setReference(sprintf('BENCH-%04d', $index + 1));
                $this->commandBus->handle($command);
            }
            $steps['update_combinations'] = $this->elapsed($start);
        } catch (Throwable $t) {
            $error = $t->getMessage();
        } finally {
            $start = hrtime(true);

            try {
                if (null !== $productId) {
                    $this->commandBus->handle(new DeleteProductCommand($productId, $shopConstraint));
                }

                if (null !== $group && $group->id) {
                    $group->delete();
                }
            } catch (Throwable $t) {
                $error = ($error ? $error . ' | ' : '') . 'Cleanup failed: ' . $t->getMessage();
            }

            $steps['cleanup'] = $this->elapsed($start);
        }

        return [
            'combinations' => $combinations,
            'steps' => $steps,
            'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
            'error' => $error,
        ];
    }

    private function elapsed(int $start): float
    {
        return round((hrtime(true) - $start) / 1e6, 1);
    }
}
