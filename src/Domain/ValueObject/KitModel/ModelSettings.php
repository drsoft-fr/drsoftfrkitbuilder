<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel;

use InvalidArgumentException;

final class ModelSettings
{
    /**
     * @param int $untrackedStockQuantity Kit quantity when no component tracks its stock (§6.1)
     * @param bool $updateDimensions Give the kit product the largest component dimensions (§5.8)
     * @param bool $resyncByCron Let the command line publish kits marked "to resync" (§6.4)
     * @param bool $showOnDeliverySlip List the components on the delivery slip (§8)
     */
    public function __construct(
        public readonly ReferencePattern $referencePattern,
        public readonly PriceRounding $priceRounding,
        public readonly int $untrackedStockQuantity = 0,
        public readonly bool $updateDimensions = false,
        public readonly bool $resyncByCron = false,
        public readonly bool $showOnDeliverySlip = true
    ) {
        if ($untrackedStockQuantity < 0) {
            throw new InvalidArgumentException('The quantity cannot be negative.');
        }
    }
}
