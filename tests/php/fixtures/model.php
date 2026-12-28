<?php

declare(strict_types=1);

/*
 * A valid model that uses every kind of rule, in its JSON form.
 */

return [
    'name' => 'Rigid fence é"\'\\',
    'description' => "Two\nlines",
    'active' => true,
    'options' => [
        ['attributeGroupId' => 2, 'defaultAttributeId' => 22, 'values' => [
            ['attributeId' => 22, 'code' => '153'],
            ['attributeId' => 21, 'code' => '123'],
        ]],
        ['attributeGroupId' => 1, 'defaultAttributeId' => 11, 'values' => [
            ['attributeId' => 11, 'code' => 'GR'],
            ['attributeId' => 12, 'code' => 'GN'],
        ]],
    ],
    'parameters' => [
        ['code' => 'LENGTH', 'label' => 'Length', 'unit' => 'm', 'defaultValue' => '25'],
        ['code' => 'RATIO', 'label' => 'Ratio', 'unit' => null, 'defaultValue' => '-0.000001'],
    ],
    'lines' => [
        [
            'code' => 'panels',
            'label' => 'Panels',
            'active' => true,
            'resolver' => ['type' => 'table', 'attributeGroupIds' => [2], 'cells' => [
                ['attributeIds' => [2 => 21], 'productId' => 101, 'combinationId' => null],
                ['attributeIds' => [2 => 22], 'productId' => 102, 'combinationId' => 7],
            ]],
            'quantityFormula' => 'ceil(LENGTH / 2.5)',
            'condition' => null,
            'mapping' => [],
        ],
        [
            'code' => 'posts',
            'label' => 'Posts',
            'active' => true,
            'resolver' => ['type' => 'fixed', 'productId' => 200, 'combinationId' => null],
            'quantityFormula' => 'line(panels) + 1',
            'condition' => ['groups' => [
                [
                    ['attributeGroupId' => 1, 'operator' => 'equals', 'attributeIds' => [11]],
                    ['attributeGroupId' => 2, 'operator' => 'not_equals', 'attributeIds' => [21]],
                ],
                [['attributeGroupId' => 1, 'operator' => 'in', 'attributeIds' => [11, 12]]],
            ]],
            'mapping' => [
                ['componentGroupId' => 5, 'type' => 'fixed', 'attributeId' => 51],
                ['componentGroupId' => 6, 'type' => 'option', 'optionGroupId' => 2, 'attributeIds' => [21 => 61, 22 => 62]],
            ],
        ],
        [
            'code' => 'later',
            'label' => 'Not ready yet',
            'active' => false,
            'resolver' => ['type' => 'none'],
            'quantityFormula' => '',
            'condition' => null,
            'mapping' => [],
        ],
    ],
    'exclusions' => [
        ['groups' => [[
            ['attributeGroupId' => 1, 'operator' => 'equals', 'attributeIds' => [12]],
            ['attributeGroupId' => 2, 'operator' => 'equals', 'attributeIds' => [22]],
        ]]],
    ],
    'settings' => [
        'referencePattern' => '{product.reference}-{option:1}-{option:2}',
        'priceRoundingStep' => '0.05',
        'untrackedStockQuantity' => 3,
        'updateDimensions' => true,
        'resyncByCron' => false,
        'showOnDeliverySlip' => true,
    ],
];
