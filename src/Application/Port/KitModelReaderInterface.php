<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Port;

/**
 * What a kit needs to know about the models, without reading them entirely.
 */
interface KitModelReaderInterface
{
    /**
     * @return array<int, string> Names of the active models, by ID
     */
    public function activeModels(): array;

    /**
     * @return string[] Names of the models whose active lines give this product
     */
    public function modelsUsing(int $productId): array;
}
