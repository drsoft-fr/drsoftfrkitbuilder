<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Diagnostic;

use AttributeGroup;
use Configuration;
use Db;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\Command\GenerateProductCombinationsCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\Command\UpdateCombinationCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\ValueObject\CombinationId;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\AddProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\DeleteProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductId;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductType;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopLogger;
use Product;
use ProductAttribute;
use Throwable;

/**
 * Measures how long the core needs to create and update N combinations (roadmap phase 1).
 *
 * Everything it creates is temporary: an attribute group with N values and a disabled product with
 * N combinations. Safety, since it writes to the catalog:
 * - one run at a time, through a MySQL named lock (released by MySQL if PHP dies);
 * - every created ID is written to a journal (configuration key) before the next step, so data
 *   left by a run that died (timeout, fatal error) is deleted at the start of the next run;
 * - each run is logged with the employee.
 * The controller only allows it in debug mode.
 */
final class CombinationBenchmark
{
    public const DEFAULT_COMBINATIONS = 300;
    public const MAX_COMBINATIONS = 1000;
    public const JOURNAL_KEY = 'DRSOFT_FR_KIT_BUILDER_BENCHMARK_JOURNAL';

    private const LABEL = 'drsoftfrkitbuilder benchmark';

    public function __construct(
        private readonly CommandBusInterface $commandBus
    ) {
    }

    /**
     * @return array{product: int|null, attribute_group: int|null} IDs left by a run that did not finish
     */
    public function leftovers(): array
    {
        $journal = json_decode((string) Configuration::getGlobalValue(self::JOURNAL_KEY), true);

        return [
            'product' => isset($journal['product']) ? (int) $journal['product'] : null,
            'attribute_group' => isset($journal['attribute_group']) ? (int) $journal['attribute_group'] : null,
        ];
    }

    /**
     * @return array{combinations: int, steps: array<string, float>, peak_memory_mb: float, error: string|null}
     */
    public function run(int $combinations, int $shopId, int $employeeId): array
    {
        $combinations = max(1, min(self::MAX_COMBINATIONS, $combinations));
        $steps = [];
        $error = null;

        if (!$this->acquireLock()) {
            return $this->result($combinations, $steps, 'Another benchmark is running.');
        }

        try {
            $start = hrtime(true);
            $error = $this->cleanup($this->leftovers(), $shopId);
            $steps['cleanup_leftovers'] = $this->elapsed($start);

            if (null === $error) {
                $error = $this->measure($combinations, $shopId, $steps);
            }
        } finally {
            $this->releaseLock();
        }

        PrestaShopLogger::addLog(
            sprintf('Combination benchmark: %d combinations, %s.', $combinations, $error ?? 'done'),
            null === $error ? 1 : 3,
            null,
            'drsoftfrkitbuilder',
            0,
            true,
            $employeeId
        );

        return $this->result($combinations, $steps, $error);
    }

    /**
     * @param array<string, float> $steps
     */
    private function measure(int $combinations, int $shopId, array &$steps): ?string
    {
        $languageId = (int) Configuration::get('PS_LANG_DEFAULT');
        $shopConstraint = ShopConstraint::shop($shopId);
        $label = self::LABEL . ' ' . date('Y-m-d H:i:s');
        $journal = ['product' => null, 'attribute_group' => null];
        $error = null;

        try {
            $start = hrtime(true);
            $group = new AttributeGroup();
            $group->name = [$languageId => $label];
            $group->public_name = [$languageId => $label];
            $group->group_type = 'select';
            $group->is_color_group = false;

            if (!$group->add()) {
                return 'The attribute group could not be created.';
            }

            $journal['attribute_group'] = (int) $group->id;
            $this->writeJournal($journal);

            $attributeIds = [];

            for ($i = 1; $i <= $combinations; ++$i) {
                $attribute = new ProductAttribute();
                $attribute->id_attribute_group = (int) $group->id;
                $attribute->name = [$languageId => 'Value ' . $i];

                if (!$attribute->add()) {
                    throw new \RuntimeException('An attribute value could not be created.');
                }

                $attributeIds[] = (int) $attribute->id;
            }
            $steps['setup_attributes'] = $this->elapsed($start);

            $start = hrtime(true);
            /** @var ProductId $product */
            $product = $this->commandBus->handle(
                new AddProductCommand(ProductType::TYPE_COMBINATIONS, $shopId, [$languageId => $label])
            );
            $journal['product'] = $product->getValue();
            $this->writeJournal($journal);
            $steps['create_product'] = $this->elapsed($start);

            $start = hrtime(true);
            /** @var CombinationId[] $combinationIds */
            $combinationIds = $this->commandBus->handle(
                new GenerateProductCombinationsCommand($product->getValue(), [(int) $group->id => $attributeIds], $shopConstraint)
            );
            $steps['generate_combinations'] = $this->elapsed($start);

            $start = hrtime(true);
            foreach (array_values($combinationIds) as $index => $combinationId) {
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
            $cleanupError = $this->cleanup($journal, $shopId);
            $steps['cleanup'] = $this->elapsed($start);

            if (null !== $cleanupError) {
                $error = null === $error ? $cleanupError : $error . ' | ' . $cleanupError;
            }
        }

        return $error;
    }

    /**
     * Deletes what a journal lists, then clears the journal. Returns an error message, or null.
     *
     * @param array{product: int|null, attribute_group: int|null} $journal
     */
    private function cleanup(array $journal, int $shopId): ?string
    {
        try {
            // Only delete what this tool created: the label guards against a stale or edited journal.
            if (null !== $journal['product'] && $this->isOwnProduct($journal['product'])) {
                $this->commandBus->handle(
                    new DeleteProductCommand($journal['product'], ShopConstraint::shop($shopId))
                );
            }

            if (null !== $journal['attribute_group']) {
                $group = new AttributeGroup($journal['attribute_group']);

                if ($group->id && $this->isOwnLabel($group->name)) {
                    $group->delete();
                }
            }

            Configuration::deleteByName(self::JOURNAL_KEY);
        } catch (Throwable $t) {
            return 'Cleanup failed: ' . $t->getMessage();
        }

        return null;
    }

    private function isOwnProduct(int $productId): bool
    {
        $product = new Product($productId);

        return $product->id && !$product->active && $this->isOwnLabel($product->name);
    }

    /**
     * @param string|array<int, string>|null $name
     */
    private function isOwnLabel(string|array|null $name): bool
    {
        foreach ((array) $name as $value) {
            if (is_string($value) && str_starts_with($value, self::LABEL . ' ')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{product: int|null, attribute_group: int|null} $journal
     */
    private function writeJournal(array $journal): void
    {
        if (!Configuration::updateGlobalValue(self::JOURNAL_KEY, json_encode($journal))) {
            throw new \RuntimeException('The benchmark journal could not be written.');
        }
    }

    private function acquireLock(): bool
    {
        return 1 === (int) Db::getInstance()->getValue(
            "SELECT GET_LOCK('" . pSQL($this->lockName()) . "', 0)"
        );
    }

    private function releaseLock(): void
    {
        Db::getInstance()->getValue("SELECT RELEASE_LOCK('" . pSQL($this->lockName()) . "')");
    }

    /**
     * Named locks are server-wide: the name includes the database and table prefix (max 64 chars).
     */
    private function lockName(): string
    {
        return 'dfkb_bench_' . md5(_DB_NAME_ . '.' . _DB_PREFIX_);
    }

    /**
     * @param array<string, float> $steps
     *
     * @return array{combinations: int, steps: array<string, float>, peak_memory_mb: float, error: string|null}
     */
    private function result(int $combinations, array $steps, ?string $error): array
    {
        return [
            'combinations' => $combinations,
            'steps' => $steps,
            // memory_reset_peak_usage() needs PHP 8.2: the peak includes the request so far.
            'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
            'error' => $error,
        ];
    }

    private function elapsed(int $start): float
    {
        return round((hrtime(true) - $start) / 1e6, 1);
    }
}
