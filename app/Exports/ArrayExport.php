<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use App\Support\SpreadsheetSafe;

/** Ekspor Excel generik: headings + rows. Teks berawalan = + - @ disimpan sebagai teks (anti formula injection). */
class ArrayExport extends SpreadsheetSafe implements FromArray, WithHeadings, ShouldAutoSize, WithCustomValueBinder
{
    public function __construct(private array $headings, private array $rows) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return $this->headings;
    }
}
