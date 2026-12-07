<?php
namespace App\Exports;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Fill;
class ControlMatriculasExport extends DefaultValueBinder implements FromArray,WithCustomValueBinder,WithEvents,WithTitle,WithStrictNullComparison
{
    public function __construct(private array $data){}
    public function title():string{return 'Control de matrículas';}
    public function bindValue(Cell $cell,$value):bool{if(is_string($value)){$cell->setValueExplicit($value,DataType::TYPE_STRING);return true;}return parent::bindValue($cell,$value);}
    private function cabecera():array{return [[$this->data['institucion'].' · C.C.T. '.$this->data['cct']],['CONTROL DE MATRÍCULAS PRO 2.0'],[$this->data['descripcion']],[$this->data['estadisticas']],...array_map(fn($s)=>[$s],$this->data['grupos'])];}
    public function array():array{return [...$this->cabecera(),$this->data['encabezados'],...$this->data['filas']];}
    public function registerEvents():array{return [AfterSheet::class=>function(AfterSheet $event){$s=$event->sheet->getDelegate();$head=count($this->cabecera())+1;$last=$head+count($this->data['filas']);for($r=1;$r<$head;$r++){$s->mergeCells("A$r:L$r");$s->getStyle("A$r")->getAlignment()->setWrapText(true);$s->getRowDimension($r)->setRowHeight($r===3||$r===4?40:25);}$s->getStyle('A1:L2')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('006492');$s->getStyle("A$head:L$head")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');$s->getStyle("A$head:L$head")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('006492');$s->freezePane('C'.($head+1));$s->setAutoFilter("A$head:L$last");foreach(array_combine(range('A','L'),[7,38,24,26,23,35,22,18,14,18,22,65]) as $c=>$w)$s->getColumnDimension($c)->setWidth($w);for($r=$head+1;$r<=$last;$r++){if($r%2===0)$s->getStyle("A$r:L$r")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F5F9');$s->getStyle("L$r")->getAlignment()->setWrapText(true);$s->getRowDimension($r)->setRowHeight(30);}}];}
}
