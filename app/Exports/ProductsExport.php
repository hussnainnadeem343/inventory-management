<?php

namespace App\Exports;

use App\Services\ProductSpreadsheetSchema;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductsExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
{
    public function __construct(
        private Builder $query,
        private bool $isLube = false
    ) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function headings(): array
    {
        $headings = [
            'ID',
            'Shop',
            'Item Name',
            'SKU',
            'Brand',
            'Category',
        ];

        if ($this->isLube) {
            array_push($headings, 'Product Classification', 'Oil Sub-Type', 'Volume (Liters)');
        }

        array_push(
            $headings,
            'Measure Unit',
            'Pack Size',
            'Low Stock Alert Quantity',
            'Expiry Date',
            'Remaining Stock',
            'Purchase Price (Rs.)',
            'Selling Price (Rs.)',
            'Purchase Amount (Rs.)',
            'Selling Amount (Rs.)',
            'Status',
            'Created At'
        );

        return $headings;
    }

    public function map($item): array
    {
        $qty = (float) ($item->quantity ?? 0);
        $purchasePrice = (float) ($item->purchase_price ?? 0);
        $sellingPrice = (float) ($item->selling_price ?? 0);

        $row = [
            $item->id,
            $item->shop->name ?? 'Default',
            $item->item_name,
            $item->sku ?: '-',
            $item->brand->name ?? '-',
            $item->category->name ?? '-',
        ];

        if ($this->isLube) {
            [$natureLabel, $subTypeLabel, $litersLabel] = ProductSpreadsheetSchema::resolveOilClassification($item);
            array_push($row, $natureLabel, $subTypeLabel, $litersLabel);
        }

        array_push(
            $row,
            $item->unit ?: '-',
            $item->pack_size !== null ? rtrim(rtrim(number_format((float) $item->pack_size, 3, '.', ''), '0'), '.') : '-',
            (float) ($item->alert_quantity ?? 0),
            $item->expiry_date?->format('Y-m-d') ?: 'N/A',
            $qty,
            round($purchasePrice, 2),
            round($sellingPrice, 2),
            round($qty * $purchasePrice, 2),
            round($qty * $sellingPrice, 2),
            ucfirst((string) $item->status),
            $item->created_at?->format('Y-m-d H:i:s') ?? ''
        );

        return $row;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
