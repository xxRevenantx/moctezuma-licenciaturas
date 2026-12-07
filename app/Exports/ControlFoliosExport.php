<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ControlFoliosExport extends DefaultValueBinder implements FromArray, WithCustomValueBinder, WithEvents, WithTitle
{
    public function __construct(private string $institucion, private string $cct, private string $descripcion, private array $encabezados, private array $filas) {}
    public function title(): string { return 'Control de folios'; }
    public function bindValue(Cell $cell, $value): bool
    {
        // Folios y matrículas siempre son texto; tampoco se interpretan fórmulas de datos ingresados.
        if (is_string($value)) { $cell->setValueExplicit($value, DataType::TYPE_STRING); return true; }
        return parent::bindValue($cell, $value);
    }
    public function array(): array
    {
        return [[$this->institucion.' · C.C.T. '.$this->cct], ['CONTROL DE FOLIOS PRO 2.0'], [$this->descripcion], $this->encabezados, ...$this->filas];
    }
    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $s = $event->sheet->getDelegate();
            foreach ([1,2,3] as $r) $s->mergeCells("A{$r}:L{$r}");
            $s->getStyle('A1:L2')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('006492');
            $s->getStyle('A3')->getAlignment()->setWrapText(true);
            $s->getRowDimension(3)->setRowHeight(42);
            $s->getStyle('A4:L4')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $s->getStyle('A4:L4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('006492');
            $s->getRowDimension(4)->setRowHeight(24);
            $last = count($this->filas)+4;
            $s->freezePane('C5');
            $s->setAutoFilter('A4:L'.max(4,$last));
            foreach (array_combine(range('A','L'), [7,38,20,24,36,23,18,19,17,18,20,17]) as $col=>$width) $s->getColumnDimension($col)->setWidth($width);
            for ($r=5; $r <= $last; $r++) {
                if ($r%2===0) $s->getStyle("A{$r}:L{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F5F9');
                $estado=$this->filas[$r-5][10];
                if (in_array($estado,['Duplicado','Con alerta'],true)) $s->getStyle("K{$r}")->getFont()->setBold(true)->getColor()->setRGB('BE123C');
            }
        }];
    }
}
