<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Composition;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\ComponentCombination;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\ComponentProduct;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * What to pick, and how many, for one kit.
 */
final class CompositionItem
{
    /**
     * Far above any real kit, far below the integer columns of PrestaShop.
     */
    public const MAX_QUANTITY = 1000000;

    /**
     * @param int $quantity At least 1
     * @param string[] $lineCodes Model lines that ask for this component
     */
    public function __construct(
        public readonly ComponentProduct $product,
        public readonly ?ComponentCombination $combination,
        public readonly int $quantity,
        public readonly array $lineCodes
    ) {
    }

    /**
     * Two lines can use the same component: orders store one row per component (specification §4).
     */
    public function merge(self $other): self
    {
        return new self(
            $this->product,
            $this->combination,
            $this->quantity + $other->quantity,
            [...$this->lineCodes, ...$other->lineCodes]
        );
    }

    public function key(): string
    {
        return $this->product->id . '-' . $this->combinationId();
    }

    /**
     * 0 for a product without combinations, as in PrestaShop.
     */
    public function combinationId(): int
    {
        return $this->combination?->id ?? 0;
    }

    public function name(): string
    {
        $label = $this->combination?->label ?? '';

        return '' === $label ? $this->product->name : $this->product->name . ' - ' . $label;
    }

    public function reference(): string
    {
        $reference = $this->combination?->reference ?? '';

        return '' === $reference ? $this->product->reference : $reference;
    }

    public function unitPrice(): Rational
    {
        return null === $this->combination
            ? $this->product->price
            : $this->product->price->add($this->combination->priceImpact);
    }

    public function unitWeight(): Rational
    {
        return null === $this->combination
            ? $this->product->weight
            : $this->product->weight->add($this->combination->weightImpact);
    }

    /**
     * Complete kits the stock of this component allows. Null when its stock is not tracked.
     */
    public function availableKits(): ?int
    {
        if (!$this->product->tracksStock) {
            return null;
        }

        return max(0, intdiv($this->combination?->quantity ?? $this->product->quantity, $this->quantity));
    }
}
