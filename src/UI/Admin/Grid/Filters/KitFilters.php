<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Grid\Filters;

use DrSoftFr\Module\KitBuilder\UI\Admin\Grid\Definition\Factory\KitGridDefinitionFactory;
use PrestaShop\PrestaShop\Core\Search\Filters;

final class KitFilters extends Filters
{
    protected $filterId = KitGridDefinitionFactory::GRID_ID;

    public static function getDefaults(): array
    {
        return [
            'limit' => 20,
            'offset' => 0,
            'orderBy' => 'id_product',
            'sortOrder' => 'asc',
            'filters' => [],
        ];
    }
}
