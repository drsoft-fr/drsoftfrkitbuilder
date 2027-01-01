<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Grid\Data;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit\KitStatus;
use DrSoftFr\Module\KitBuilder\UI\Admin\Presenter\KitPresenter;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Util\DateTime\DateTime;

/**
 * Turns the stored values of the kits grid into words.
 */
final class KitGridDataFactory implements GridDataFactoryInterface
{
    public function __construct(
        private readonly GridDataFactoryInterface $rows,
        private readonly KitPresenter $presenter
    ) {
    }

    public function getData(SearchCriteriaInterface $searchCriteria): GridData
    {
        $data = $this->rows->getData($searchCriteria);

        return new GridData(
            new RecordCollection(array_map($this->row(...), $data->getRecords()->all())),
            $data->getRecordsTotal(),
            $data->getQuery()
        );
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function row(array $row): array
    {
        // Not strict: one damaged kit must not hide the list. Its page tells what is wrong.
        $status = $this->presenter->status(KitStatus::tryFrom((string) $row['status']) ?? KitStatus::Error);
        $parameters = [];

        foreach ((array) json_decode((string) $row['parameters'], true) as $code => $value) {
            $parameters[] = $code . ' = ' . (is_scalar($value) ? $value : '?');
        }

        return [
            'product_name' => $this->presenter->productName((int) $row['id_product'], $row['product_name']),
            'parameters' => implode(', ', $parameters),
            'status' => $status['label'],
            'status_color' => $status['color'],
            // The date column of 8.x knows this value only: it prints the current time for null.
            'last_sync_date' => $row['last_sync_date'] ?? DateTime::NULL_VALUE,
        ] + $row;
    }
}
