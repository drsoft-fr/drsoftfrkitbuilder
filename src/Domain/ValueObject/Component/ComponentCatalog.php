<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component;

/**
 * The component products one calculation needs, loaded once (specification §10.3).
 */
final class ComponentCatalog
{
    /**
     * @var array<int, ComponentProduct>
     */
    private array $products = [];

    /**
     * @param ComponentProduct[] $products
     */
    public function __construct(array $products)
    {
        foreach ($products as $product) {
            $this->products[$product->id] = $product;
        }
    }

    public function product(int $productId): ?ComponentProduct
    {
        return $this->products[$productId] ?? null;
    }
}
