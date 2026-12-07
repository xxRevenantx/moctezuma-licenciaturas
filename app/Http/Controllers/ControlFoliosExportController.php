<?php

namespace App\Http\Controllers;

use App\Exports\ControlFoliosExport;
use App\Models\Escuela;
use App\Services\ControlFoliosService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;

class ControlFoliosExportController extends Controller
{
    public function __invoke(Request $request, string $formato, ControlFoliosService $service)
    {
        Gate::authorize('admin.administracion');
        abort_unless(in_array($formato, ['pdf', 'word', 'excel'], true), 404);
        $filtros = $request->validate([
            'estado' => ['nullable', Rule::in(ControlFoliosService::ESTADOS)],
            'bajas' => ['nullable', Rule::in(['excluir', 'incluir', 'solo'])],
            'licenciatura_id' => 'nullable|integer|min:1', 'modalidad_id' => 'nullable|integer|min:1',
            'generacion_id' => 'nullable|integer|min:1', 'search' => 'nullable|string|max:150',
        ]);
        $calendario = $service->calendario();
        $query = $service->ordenar($service->filtrarEstado($service->consulta($calendario, $filtros), $filtros['estado'] ?? 'faltantes'));
        $alumnos = $query->get();
        $escuela = Escuela::query()->first();
        $institucion = $escuela?->nombre ?? 'CENTRO UNIVERSITARIO MOCTEZUMA A.C.';
        $cct = $escuela?->CCT ?? '12PSU0173I';
        $fecha = now()->format('d/m/Y H:i');
        $nombre = 'control-folios-'.now()->format('Y-m-d_His');
        $encabezados = ['No.', 'Alumno', 'Matrícula SEG', 'ID interno', 'Licenciatura', 'Modalidad', 'Generación', 'Fin generación', 'Situación', 'Folio', 'Estado', 'Coincidencias'];
        $filas = $alumnos->values()->map(function ($a, $i) use ($calendario) {
            return [$i+1, trim($a->apellido_paterno.' '.$a->apellido_materno.' '.$a->nombre), (string) $a->matricula,
                (string) $a->matricula_interna, $a->licenciatura ?? '', $a->modalidad ?? '', $a->generacion ?? '',
                $calendario[$a->generacion_id]['termino'] ?? '', ucfirst($a->situacion), (string) $a->folio,
                ControlFoliosService::etiqueta($a->estado_folio), $a->estado_folio === 'duplicado' ? (int) $a->coincidencias_folio : ''];
        })->all();
        $estado = $filtros['estado'] ?? 'faltantes';
        $alcance = match($filtros['bajas'] ?? 'excluir') {'solo'=>'Solo bajas e inactivos','incluir'=>'Incluye bajas e inactivos',default=>'Activos y egresados, sin bajas'};
        $descripcion = 'Corte: '.$fecha.' | '.$alcance.' | Estado: '.match($estado) {'todos'=>'Todos', 'faltantes'=>'Todos los faltantes', default=>ControlFoliosService::etiqueta($estado)}.' | Total: '.count($filas);
        foreach (['licenciatura_id'=>['licenciaturas','nombre','Licenciatura'], 'modalidad_id'=>['modalidades','nombre','Modalidad'], 'generacion_id'=>['generaciones','generacion','Generación']] as $campo => [$tabla,$col,$label]) {
            if (!empty($filtros[$campo])) $descripcion .= ' | '.$label.': '.(\Illuminate\Support\Facades\DB::table($tabla)->where('id',$filtros[$campo])->value($col) ?? 'Sin coincidencias');
        }
        if (!empty($filtros['search'])) $descripcion .= ' | Búsqueda: '.$filtros['search'];
        if ($formato === 'pdf') {
            return Pdf::loadView('admin.documentacion.control-folios.reporte-pdf', compact('institucion','cct','descripcion','encabezados','filas'))->setPaper('legal', 'landscape')->stream($nombre.'.pdf');
        }
        if ($formato === 'excel') {
            return Excel::download(new ControlFoliosExport($institucion, $cct, $descripcion, $encabezados, $filas), $nombre.'.xlsx');
        }
        Settings::setOutputEscapingEnabled(true);
        $word = new PhpWord();
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize(8);
        $section = $word->addSection(['orientation'=>'landscape','pageSizeW'=>20160,'pageSizeH'=>12240,'marginLeft'=>600,'marginRight'=>600,'marginTop'=>650,'marginBottom'=>650]);
        $header = $section->addHeader();
        $header->addText($institucion.' · C.C.T. '.$cct, ['bold'=>true,'size'=>11,'color'=>'006492']);
        $section->addText('CONTROL DE FOLIOS PRO 2.0', ['bold'=>true,'size'=>17,'color'=>'006492']);
        $section->addText($descripcion, ['size'=>9,'color'=>'475569'], ['spaceAfter'=>180]);
        $table = $section->addTable(['borderSize'=>4,'borderColor'=>'CBD5E1','cellMargin'=>65]);
        $anchos = [500,3000,1550,1700,2950,1600,1250,1300,1250,1300,1400,900];
        $table->addRow(null, ['tblHeader'=>true,'cantSplit'=>true]);
        foreach ($encabezados as $i=>$titulo) $table->addCell($anchos[$i], ['bgColor'=>'006492'])->addText($titulo, ['bold'=>true,'color'=>'FFFFFF','size'=>8]);
        foreach ($filas as $n=>$fila) {
            $table->addRow(null, ['cantSplit'=>true]);
            foreach ($fila as $i=>$valor) $table->addCell($anchos[$i], ['bgColor'=>$n%2 ? 'F1F5F9':'FFFFFF'])->addText((string)$valor, ['size'=>8]);
        }
        if (!$filas) $section->addText('No hay registros para los filtros seleccionados.');
        $section->addFooter()->addPreserveText('Control escolar · Página {PAGE} de {NUMPAGES}', ['size'=>8,'color'=>'475569']);
        $temp = tempnam(sys_get_temp_dir(), 'folios_');
        abort_if($temp === false, 500, 'No se pudo preparar el reporte Word.');
        try { IOFactory::createWriter($word, 'Word2007')->save($temp); }
        catch (\Throwable $e) { @unlink($temp); throw $e; }
        return response()->download($temp, $nombre.'.docx', ['Content-Type'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->deleteFileAfterSend(true);
    }
}
