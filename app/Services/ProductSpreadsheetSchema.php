<?php

namespace App\Services;

use App\Models\InventoryItem;

class ProductSpreadsheetSchema
{
    public static function sampleDefinition(bool $isLube): array
    {
        if ($isLube) {
            return [
                'headings' => [
                    'Item Name',
                    'SKU',
                    'Brand',
                    'Category',
                    'Product Classification',
                    'Oil Sub-Type',
                    'Volume (Liters)',
                    'Measure Unit',
                    'Pack Size',
                    'Low Stock Alert Quantity',
                    'Expiry Date',
                    'Purchase Price',
                    'Selling Price',
                    'Opening Stock',
                    'Status',
                ],
                'rows' => [
                    [
                        'Shell Helix HX7 10W-40 4L',
                        'SH-HX7-4L',
                        'Shell',
                        'Engine Oils',
                        'oil',
                        'packaged',
                        '4',
                        'CAN',
                        '4',
                        '5',
                        now()->addYears(2)->format('Y-m-d'),
                        '4200.00',
                        '4950.00',
                        '12',
                        'active',
                    ],
                    [
                        'Caltex Delo Gold 15W-40 (Loose)',
                        'CAL-DELO-L',
                        'Caltex',
                        'Loose Oils',
                        'oil',
                        'loose',
                        '1',
                        'LTR',
                        '1',
                        '50',
                        '',
                        '950.00',
                        '1200.00',
                        '200',
                        'active',
                    ],
                    [
                        'Shell Rimula R4 15W-40 208L Drum',
                        'SH-R4-208',
                        'Shell',
                        'Bulk Drums',
                        'oil',
                        'drum',
                        '208',
                        'DRUM',
                        '208',
                        '1',
                        '',
                        '185000.00',
                        '210000.00',
                        '2',
                        'active',
                    ],
                    [
                        'Toyota Genuine Oil Filter',
                        'TOY-OF-01',
                        'Toyota',
                        'Oil Filters',
                        'general',
                        '',
                        '',
                        'PCS',
                        '1',
                        '10',
                        '',
                        '650.00',
                        '950.00',
                        '25',
                        'active',
                    ],
                ],
            ];
        }

        return [
            'headings' => [
                'Item Name',
                'SKU',
                'Brand',
                'Category',
                'Measure Unit',
                'Pack Size',
                'Low Stock Alert Quantity',
                'Expiry Date',
                'Purchase Price',
                'Selling Price',
                'Opening Stock',
                'Status',
            ],
            'rows' => [
                [
                    'Matte Velvet Lipstick Red',
                    'LIP-RED-01',
                    'Rivaj UK',
                    'Cosmetics',
                    'PCS',
                    '1',
                    '5',
                    now()->addYear()->format('Y-m-d'),
                    '250.00',
                    '450.00',
                    '20',
                    'active',
                ],
                [
                    'Waterproof Liquid Eyeliner Black',
                    'EYE-BLK-02',
                    'Golden Rose',
                    'Eye Makeup',
                    'PCS',
                    '1',
                    '3',
                    now()->addMonths(18)->format('Y-m-d'),
                    '180.00',
                    '320.00',
                    '15',
                    'active',
                ],
                [
                    'Aloe Vera Face Wash 150ml',
                    'FW-ALOE-150',
                    'Himalaya',
                    'Skincare',
                    'BOTTLE',
                    '150',
                    '6',
                    now()->addYears(2)->format('Y-m-d'),
                    '290.00',
                    '420.00',
                    '30',
                    'active',
                ],
            ],
        ];
    }

    public static function resolveOilClassification(InventoryItem $item): array
    {
        if ($item->isLoose()) {
            return ['Engine Oil / Bulk Lubricant', 'Loose', $item->liters ?? 1];
        }

        if ($item->isDrum()) {
            return ['Engine Oil / Bulk Lubricant', 'Drum', $item->liters ?? ''];
        }

        if (($item->liters ?? 0) > 0 && in_array(strtoupper((string) ($item->unit ?? '')), ['LTR', 'LITER', 'CAN', 'BOTTLE'], true)) {
            return ['Engine Oil / Bulk Lubricant', 'Packaged', $item->liters];
        }

        return ['Standard Product / Part', '-', '-'];
    }
}
