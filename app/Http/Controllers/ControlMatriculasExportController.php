<?php
namespace App\Http\Controllers;
use App\Exports\ControlMatriculasExport;
use App\Models\Escuela;
use App\Services\Matriculas\ControlMatriculasService as Control;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
class ControlMatriculasExportController extends Controller
{
    public function plantilla(){Gate::authorize('admin.administracion');$book=new Spreadsheet();$s=$book->getActiveSheet();$s->setTitle('Importar SEG');$s->fromArray(['tipo','identificador','matricula_seg'],null,'A1');$s->getStyle('A1:C1')->getFont()->setBold(true);$s->getStyle('A2:C101')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);foreach(['A'=>18,'B'=>30,'C'=>35] as $c=>$w)$s->getColumnDimension($c)->setWidth($w);return response()->streamDownload(function()use($book){(new Xlsx($book))->save('php://output');$book->disconnectWorksheets();},'plantilla-matriculas-seg.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);}
    public function __invoke(Request $request,string $formato,Control $s){
        Gate::authorize('admin.administracion');abort_unless(in_array($formato,['pdf','word','excel'],true),404);
        $f=$request->validate(['estado'=>['nullable',Rule::in(array_keys(Control::ESTADOS))],'generaciones'=>['nullable',Rule::in(array_keys(Control::GENERACIONES))],'grupo'=>['nullable',Rule::in(array_keys(Control::GRUPOS))],'bajas'=>'nullable|in:excluir,incluir,solo','search'=>'nullable|string|max:150','licenciatura_id'=>'nullable|integer|min:1','modalidad_id'=>'nullable|integer|min:1','generacion_id'=>'nullable|integer|min:1','cuatrimestre_id'=>'nullable|integer|min:1']);
        $grupo=$f['grupo']??'ninguno';$q=$s->filtrar($s->consulta($f),$f['estado']??'todos');$rows=$s->ordenar(clone $q,$grupo)->get();
        // Estadística calculada desde las mismas filas exportadas, sin paginación.
        $stats=function($rows){$n=$rows->count();$sum=fn($k)=>$rows->sum(fn($a)=>(int)$a->$k);return "Total: $n · SEG válida: ".$sum('valida').' · Avance: '.($n?round(100*$sum('valida')/$n,1):0).'% · Faltantes: '.$sum('faltante').' · Prioritarias: '.$sum('prioritaria').' · Pendientes: '.$sum('pendiente').' · Formato: '.$sum('formato').' · Duplicadas: '.$sum('duplicada').' · Sin interno: '.$sum('sin_interno').' · CURP duplicadas: '.$sum('curp_duplicada').' · Plazo por verificar: '.$sum('revision');};
        $e=Escuela::query()->first();$institucion=$e?->nombre??'CENTRO UNIVERSITARIO MOCTEZUMA A.C.';$cct=$e?->CCT??'12PSU0173I';$politica=$s->politica();
        $descripcion='Corte: '.now()->format('d/m/Y H:i').' · '.Control::ESTADOS[$f['estado']??'todos'].' · Generaciones: '.Control::GENERACIONES[$f['generaciones']??'todos'].' · '.match($f['bajas']??'excluir'){'solo'=>'Solo bajas','incluir'=>'Incluye bajas',default=>'Activos y egresados'}.' · Agrupación: '.Control::GRUPOS[$grupo].' · Plazo: '.$politica['plazo'].' '.$politica['modo'].' · Próximas: '.$politica['proximos'].' días';
        foreach(['licenciatura_id'=>['licenciaturas','nombre'],'modalidad_id'=>['modalidades','nombre'],'generacion_id'=>['generaciones','generacion'],'cuatrimestre_id'=>['cuatrimestres','nombre_cuatrimestre']] as $k=>[$t,$col])if(!empty($f[$k]))$descripcion.=' · '.(DB::table($t)->where('id',$f[$k])->value($col)??'Sin coincidencias');if(!empty($f['search']))$descripcion.=' · Búsqueda: '.$f['search'];
        $estadisticas=$stats($rows);$grupos=$grupo==='ninguno'?[]:$rows->groupBy(fn($a)=>$a->$grupo??'Sin asignar')->map(fn($r,$k)=>$k.' — '.$stats($r))->values()->all();
        $encabezados=['No.','Alumno','CURP','Matrícula SEG','Control interno','Licenciatura','Modalidad','Generación','Cuatrimestre','Situación','Estado generación','Diagnósticos'];
        $filas=$rows->values()->map(fn($a,$i)=>[$i+1,trim($a->apellido_paterno.' '.$a->apellido_materno.' '.$a->nombre),(string)$a->curp,(string)$a->matricula,(string)$a->matricula_interna,(string)$a->licenciatura,(string)$a->modalidad,(string)$a->generacion,(string)$a->cuatrimestre,ucfirst($a->situacion),Control::GENERACIONES[$a->estado_generacion],Control::diagnosticos($a)])->all();
        $data=compact('institucion','cct','descripcion','estadisticas','grupos','encabezados','filas');$nombre='control-matriculas-'.now()->format('Y-m-d_His');
        if($formato==='pdf')return Pdf::loadView('admin.documentacion.control-matriculas.reporte-pdf',$data)->setPaper('legal','landscape')->stream($nombre.'.pdf');
        if($formato==='excel')return Excel::download(new ControlMatriculasExport($data),$nombre.'.xlsx');
        Settings::setOutputEscapingEnabled(true);$word=new PhpWord();$word->setDefaultFontName('Arial');$word->setDefaultFontSize(8);$section=$word->addSection(['orientation'=>'landscape','pageSizeW'=>20160,'pageSizeH'=>12240,'marginLeft'=>600,'marginRight'=>600,'marginTop'=>650,'marginBottom'=>650]);$section->addHeader()->addText($institucion.' · C.C.T. '.$cct,['bold'=>true,'size'=>11,'color'=>'006492']);$section->addText('CONTROL DE MATRÍCULAS PRO 2.0',['bold'=>true,'size'=>16,'color'=>'006492']);$section->addText($descripcion,['size'=>9]);$section->addText($estadisticas,['bold'=>true,'size'=>9]);foreach($grupos as $g)$section->addText($g,['size'=>8]);$table=$section->addTable(['borderSize'=>4,'borderColor'=>'CBD5E1','cellMargin'=>60]);$w=[450,2650,1850,1800,1300,2250,1300,1250,950,1200,1300,2500];$table->addRow(null,['tblHeader'=>true,'cantSplit'=>true]);foreach($encabezados as $i=>$h)$table->addCell($w[$i],['bgColor'=>'006492'])->addText($h,['color'=>'FFFFFF','bold'=>true]);foreach($filas as $n=>$fila){$table->addRow(null,['cantSplit'=>true]);foreach($fila as $i=>$v)$table->addCell($w[$i],['bgColor'=>$n%2?'F1F5F9':'FFFFFF'])->addText((string)$v);}if(!$filas)$section->addText('Sin registros para los filtros.');$section->addFooter()->addPreserveText('Control escolar · Página {PAGE} de {NUMPAGES}',['size'=>8]);$temp=tempnam(sys_get_temp_dir(),'matriculas_');abort_if($temp===false,500);try{IOFactory::createWriter($word,'Word2007')->save($temp);}catch(\Throwable $e){@unlink($temp);throw $e;}return response()->download($temp,$nombre.'.docx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->deleteFileAfterSend(true);
    }
}
