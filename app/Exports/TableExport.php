<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromIterator;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/** A workbook with one sheet for each table. */
class TableExport implements WithMultipleSheets
{
    /** @param list<array{title: string, head: list<string>, rows: iterable}> $tables */
    public function __construct(private array $tables) {}

    public function sheets(): array
    {
        $many = count($this->tables) > 1;

        return array_map(fn ($t, $i) => new class($t, $many ? ($i + 1).'. ' : '') extends DefaultValueBinder implements FromIterator, WithColumnWidths, WithCustomValueBinder, WithEvents, WithHeadings, WithTitle
        {
            public function __construct(private array $table, private string $prefix) {}

            public function iterator(): \Iterator
            {
                foreach ($this->table['rows'] as $row) {
                    yield $row;
                }
            }

            public function headings(): array
            {
                return $this->table['head'];
            }

            public function title(): string
            {
                return mb_substr($this->prefix.str_replace(['[', ']', ':', '*', '?', '/', '\\', "'"], ' ', $this->table['title']), 0, 31);
            }

            public function columnWidths(): array
            {
                $widths = [];
                foreach ($this->table['head'] as $i => $head) {
                    $widths[Coordinate::stringFromColumnIndex($i + 1)] = $i === 0 && count($this->table['head']) < 12 ? 38 : max(16, mb_strlen($head) + 4);
                }

                return $widths;
            }

            /** Text stays text, so a value that starts with "=" is never run as a formula and long numbers keep their digits. */
            public function bindValue(Cell $cell, $value): bool
            {
                $value === null ? $cell->setValue(null) : $cell->setValueExplicit($value, is_int($value) || is_float($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);

                return true;
            }

            public function registerEvents(): array
            {
                return [AfterSheet::class => function (AfterSheet $event) {
                    $sheet = $event->sheet->getDelegate();
                    $sheet->setRightToLeft(app()->getLocale() === 'ar');
                    $sheet->freezePane('A2');
                    $style = $sheet->getStyle('A1:'.Coordinate::stringFromColumnIndex(count($this->table['head'])).'1');
                    $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                    $style->getFill()->setFillType('solid')->getStartColor()->setRGB('0E6B63');
                }];
            }
        }, $this->tables, array_keys($this->tables));
    }
}
