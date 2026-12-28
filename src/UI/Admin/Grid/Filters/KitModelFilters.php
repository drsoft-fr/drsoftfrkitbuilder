<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Grid\Filters;

use DrSoftFr\Module\KitBuilder\UI\Admin\Grid\Definition\Factory\KitModelGridDefinitionFactory;
use PrestaShop\PrestaShop\Core\Search\Filters;

final class KitModelFilters extends Filters
{
    protected $filterId = KitModelGridDefinitionFactory::GRID_ID;

    public static function getDefaults(): array
    {
        return [
            'limit' => 20,
            'offset' => 0,
            'orderBy' => 'id',
            'sortOrder' => 'asc',
            'filters' => [],
        ];
    }
}
