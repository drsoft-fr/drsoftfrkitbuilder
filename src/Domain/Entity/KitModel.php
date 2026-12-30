<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Entity;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Condition\Condition;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Line;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ModelSettings;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Option;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Parameter;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\PriceRounding;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\ReferencePattern;

/**
 * Reusable set of rules (specification §5). It may be incomplete or wrong while it is being
 * edited: ModelValidator says so, and KitCalculator refuses to compute an invalid one.
 */
final class KitModel
{
    /**
     * @param string $name For the administrator only
     * @param Option[] $options In display order
     * @param Parameter[] $parameters
     * @param Line[] $lines In display order
     * @param Condition[] $exclusions Option sets matching one of them are not sold
     * @param int|null $id Null until the first save
     * @param int $revision Last saved revision, 0 before the first save
     * @param int $lockVersion Version that was read: a save based on an older one is refused (§7.6)
     */
    public function __construct(
        public readonly string $name,
        public readonly array $options,
        public readonly array $parameters,
        public readonly array $lines,
        public readonly array $exclusions,
        public readonly ModelSettings $settings,
        public readonly string $description = '',
        public readonly bool $active = true,
        public readonly ?int $id = null,
        public readonly int $revision = 0,
        public readonly int $lockVersion = 0
    ) {
    }

    /**
     * Starting point of a new model.
     */
    public static function blank(): self
    {
        return new self('', [], [], [], [], new ModelSettings(new ReferencePattern(''), PriceRounding::none()));
    }

    /**
     * Same rules, once saved under this identity.
     */
    public function savedAs(int $id, int $revision, int $lockVersion): self
    {
        return new self(
            $this->name,
            $this->options,
            $this->parameters,
            $this->lines,
            $this->exclusions,
            $this->settings,
            $this->description,
            $this->active,
            $id,
            $revision,
            $lockVersion
        );
    }

    /**
     * Same rules, as a new model that is not saved yet.
     */
    public function copyAs(string $name): self
    {
        return new self(
            $name,
            $this->options,
            $this->parameters,
            $this->lines,
            $this->exclusions,
            $this->settings,
            $this->description,
            $this->active
        );
    }

    public function option(int $attributeGroupId): ?Option
    {
        foreach ($this->options as $option) {
            if ($option->attributeGroupId === $attributeGroupId) {
                return $option;
            }
        }

        return null;
    }

    /**
     * @return Line[]
     */
    public function activeLines(): array
    {
        return array_values(array_filter($this->lines, static fn (Line $line): bool => $line->active));
    }
}
