<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel;

/**
 * Attribute value used by a kit, with its short code for references.
 */
final class OptionValue
{
    public function __construct(
        public readonly int $attributeId,
        public readonly string $code
    ) {
    }
}
