<?php

namespace App\Exports;

use App\Models\InventoryItem;
use App\Services\ProductSpreadsheetSchema;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class InventoryExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    public function __construct(
        private array $filters,
        private bool $includePrices = true,
        private ?array $shopIds = null,
        private bool $isLube = false
    ) {}

    public function query(): Builder
    {
        return InventoryItem::query()
            ->with(['brand', 'category', 'creator', 'shop'])
            ->when($this->shopIds !== null, fn (Builder $q) => $q->whereIn('shop_id', $this->shopIds))
            ->filtered($this->filters)
            ->latest();
    }

    public function headings(): array
    {
        $headings = [
            'ID',
            'Shop',
            'Product Name',
            'SKU',
            'Brand',
            'Category',
        ];

        if ($this->isLube) {
            array_push($headings, 'Product Classification', 'Oil Sub-Type', 'Volume (Liters)');
        }

        array_push(
            $headings,
            'Initial Quantity',
            'Sold Quantity',
            'Remaining Stock',
            'Pack / Variant',
            'Expiry Date'
        );

        if ($this->includePrices) {
            array_push(
                $headings,
                'Purchase Price (Rs.)',
                'Selling Price (Rs.)',
                'Purchase Amount (Rs.)',
                'Selling Amount (Rs.)'
            );
        }

        return [...$headings, 'Status', 'Created By', 'Created At'];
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
            $item->initial_quantity,
            $item->sold_quantity,
            $item->quantity,
            $item->pack_label ?: '-',
            $item->expiry_date?->format('Y-m-d') ?: 'N/A'
        );

        if ($this->includePrices) {
            array_push(
                $row,
                round($purchasePrice, 2),
                round($sellingPrice, 2),
                round($qty * $purchasePrice, 2),
                round($qty * $sellingPrice, 2)
            );
        }

        return [
            ...$row,
            ucfirst($item->status),
            $item->creator->name ?? 'System',
            $item->created_at->format('Y-m-d H:i:s'),
        ];
    }
}
