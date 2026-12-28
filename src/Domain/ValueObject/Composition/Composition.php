<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Composition;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Component\Dimensions;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Components of one kit combination, each one once.
 */
final class Composition
{
    /**
     * @var CompositionItem[]
     */
    public readonly array $components;

    /**
     * @param CompositionItem[] $components The same component may come several times
     */
    public function __construct(array $components)
    {
        $merged = [];

        foreach ($components as $component) {
            $key = $component->key();
            $merged[$key] = isset($merged[$key]) ? $merged[$key]->merge($component) : $component;
        }

        $this->components = array_values($merged);
    }

    public function isEmpty(): bool
    {
        return [] === $this->components;
    }

    public function price(): Rational
    {
        return $this->sum(static fn (CompositionItem $component): Rational => $component->unitPrice());
    }

    public function weight(): Rational
    {
        return $this->sum(static fn (CompositionItem $component): Rational => $component->unitWeight());
    }

    /**
     * Complete kits the component stock allows (specification §6.1).
     *
     * @param int $untrackedQuantity Answer when no component tracks its stock
     */
    public function availableQuantity(int $untrackedQuantity): int
    {
        $quantities = [];

        foreach ($this->components as $component) {
            $quantity = $component->availableKits();

            if (null !== $quantity) {
                $quantities[] = $quantity;
            }
        }

        return [] === $quantities ? $untrackedQuantity : min($quantities);
    }

    public function dimensions(): ?Dimensions
    {
        $envelope = null;

        foreach ($this->components as $component) {
            $dimensions = $component->product->dimensions;
            $envelope = null === $envelope ? $dimensions : $envelope->envelope($dimensions);
        }

        return $envelope;
    }

    /**
     * @param callable(CompositionItem): Rational $unitValue
     */
    private function sum(callable $unitValue): Rational
    {
        $total = Rational::fromInt(0);

        foreach ($this->components as $component) {
            $total = $total->add($unitValue($component)->multiply(Rational::fromInt($component->quantity)));
        }

        return $total;
    }
}
