<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Exception\Model;

use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;

/**
 * A model uses items that cannot be told for sure in this shop: nothing was exported or imported.
 *
 * @phpstan-type Problem array{type: string, name: string, parent: string, ambiguous: bool}
 */
final class MissingCatalogItemsException extends ApplicationException
{
    public const GROUP = 'group';
    public const ATTRIBUTE = 'attribute';
    public const PRODUCT = 'product';
    public const COMBINATION = 'combination';

    /**
     * @param Problem[] $items
     *        `parent`: group of an attribute, product of a combination, reference of a product.
     *        `ambiguous`: several items match, instead of none
     */
    public function __construct(public readonly array $items)
    {
        parent::__construct(sprintf('%d item(s) of the model cannot be found in the shop.', count($items)));
    }
}
