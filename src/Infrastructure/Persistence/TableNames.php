<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Persistence;

/**
 * Names of the module tables, without the shop table prefix (specification §4).
 */
final class TableNames
{
    public const PREFIX = 'drsoft_fr_kit_builder_';

    public const MODEL = self::PREFIX . 'model';
    public const MODEL_OPTION = self::PREFIX . 'model_option';
    public const MODEL_OPTION_VALUE = self::PREFIX . 'model_option_value';
    public const MODEL_PARAMETER = self::PREFIX . 'model_parameter';
    public const MODEL_LINE = self::PREFIX . 'model_line';
    public const MODEL_REVISION = self::PREFIX . 'model_revision';
    public const KIT = self::PREFIX . 'kit';
    public const KIT_COMBINATION = self::PREFIX . 'kit_combination';
    public const COMPONENT_INDEX = self::PREFIX . 'component_index';
    public const ORDER_COMPOSITION = self::PREFIX . 'order_composition';
    public const SYNC_LOG = self::PREFIX . 'sync_log';

    /**
     * In creation order: a table only references tables listed before it.
     */
    public const ALL = [
        self::MODEL,
        self::MODEL_OPTION,
        self::MODEL_OPTION_VALUE,
        self::MODEL_PARAMETER,
        self::MODEL_LINE,
        self::MODEL_REVISION,
        self::KIT,
        self::KIT_COMBINATION,
        self::COMPONENT_INDEX,
        self::ORDER_COMPOSITION,
        self::SYNC_LOG,
    ];

    private function __construct()
    {
    }
}
