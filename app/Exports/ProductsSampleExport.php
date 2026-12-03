<?php

namespace App\Exports;

use App\Services\ProductSpreadsheetSchema;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductsSampleExport implements FromArray, WithHeadings, ShouldAutoSize, WithStyles
{
    private array $definition;

    public function __construct(private bool $isLube)
    {
        $this->definition = ProductSpreadsheetSchema::sampleDefinition($this->isLube);
    }

    public function headings(): array
    {
        return $this->definition['headings'];
    }

    public function array(): array
    {
        return $this->definition['rows'];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
