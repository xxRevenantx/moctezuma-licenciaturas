<?php
namespace App\Livewire\Admin\Documentacion;

use App\Models\Inscripcion;
use App\Models\MatriculaBitacora;
use App\Services\Matriculas\ControlMatriculasService as Control;
use App\Services\Matriculas\CapturaMatriculasService as Captura;
use App\Services\Matriculas\ExpedicionMatriculasService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Illuminate\Validation\ValidationException;

class ControlMatriculas extends Component
{
    use WithPagination, WithFileUploads;
    #[Url] public string $estado='todos';
    public string $licenciatura_id='', $modalidad_id='', $generacion_id='', $cuatrimestre_id='', $generaciones='todos', $bajas='excluir', $search='', $grupo='ninguno';
    public string $modo='cuatrimestre';
    public int $plazo=2, $proximos=90;
    public bool $config=false;
    public array $seleccion=[], $nuevos=[], $quitar=[];
    #[Locked] public array $captura=[];
    #[Locked] public string $origen='control_matriculas';
    #[Locked] public bool $prevalidado=false;
    #[Locked] public ?int $historialId=null;
    public string $motivo='', $mensaje='';
    public $archivo;
    public function mount(): void { Gate::authorize('admin.administracion'); $this->cargarPolitica(); }
    private function cargarPolitica(): void { $p=app(Control::class)->politica(); $this->modo=$p['modo'];$this->plazo=$p['plazo'];$this->proximos=$p['proximos']; }
    private function filtros(): array { return ['estado'=>$this->estado,'licenciatura_id'=>$this->licenciatura_id,'modalidad_id'=>$this->modalidad_id,'generacion_id'=>$this->generacion_id,'cuatrimestre_id'=>$this->cuatrimestre_id,'generaciones'=>$this->generaciones,'bajas'=>$this->bajas,'search'=>mb_substr($this->search,0,150),'grupo'=>$this->grupo]; }
    private function resultados() { $s=app(Control::class);return $s->ordenar($s->filtrar($s->consulta($this->filtros()),$this->estado),$this->grupo); }
    public function updated($property): void {
        if(in_array($property,array_keys($this->filtros()),true)){ $this->seleccion=[];$this->resetPage(); }
        if(str_starts_with($property,'nuevos')||str_starts_with($property,'quitar')) { $this->prevalidado=false; $this->mensaje=''; }
    }
    public function updatingPaginators(): void { $this->seleccion=[]; }
    public function seleccionarEstado(string $estado): void { Gate::authorize('admin.administracion'); if(isset(Control::ESTADOS[$estado])){$this->estado=$estado;$this->seleccion=[];$this->resetPage();} }
    public function limpiar(): void { Gate::authorize('admin.administracion');$this->reset(['estado','licenciatura_id','modalidad_id','generacion_id','cuatrimestre_id','generaciones','bajas','search','grupo','seleccion']);$this->resetPage(); }
    public function seleccionarPagina(): void { Gate::authorize('admin.administracion');$this->seleccion=$this->resultados()->forPage($this->getPage(),25)->pluck('id')->map(fn($id)=>(string)$id)->all(); }
    public function seleccionarFiltrados(): void { Gate::authorize('admin.administracion');$ids=$this->resultados()->limit(101)->pluck('id');if($ids->count()>100)throw ValidationException::withMessages(['seleccion'=>'Más de 100 registros; reduce los filtros.']);$this->seleccion=$ids->map(fn($id)=>(string)$id)->all(); }
    private function seleccionados(?int $id=null) { $ids=array_values(array_unique(array_map('intval',$id===null?$this->seleccion:[$id])));if(!$ids||count($ids)>100||in_array(0,$ids,true))throw ValidationException::withMessages(['seleccion'=>'Selecciona entre 1 y 100 alumnos.']);$rows=$this->resultados()->whereIn('id',$ids)->get();if($rows->count()!==count($ids))throw ValidationException::withMessages(['seleccion'=>'La selección ya no coincide con los filtros.']);return $rows; }
    public function abrirConfig(): void { Gate::authorize('admin.administracion');$this->cargarPolitica();$this->config=true; }
    public function guardarConfig(): void { Gate::authorize('admin.administracion');$this->validate(['modo'=>'required|in:cuatrimestre,dias','plazo'=>'required|integer|min:1|max:'.($this->modo==='dias'?1095:9),'proximos'=>'required|integer|min:1|max:365']);if(!Schema::hasTable('control_matriculas_config'))throw ValidationException::withMessages(['config'=>'Ejecuta php artisan migrate primero.']);DB::table('control_matriculas_config')->upsert([['id'=>1,'modo'=>$this->modo,'plazo'=>$this->plazo,'proximos'=>$this->proximos,'created_at'=>now(),'updated_at'=>now()]],['id'],['modo','plazo','proximos','updated_at']);$this->config=false;$this->mensaje='Política institucional actualizada.';$this->seleccion=[];$this->resetPage();$this->dispatch('refreshHeader'); }
    private function llenar($rows,array $valores=[],string $origen='control_matriculas'): void { $this->cancelarCaptura();$this->origen=$origen;foreach($rows as $a){$this->captura[$a->id]=['nombre'=>trim($a->apellido_paterno.' '.$a->apellido_materno.' '.$a->nombre),'anterior'=>$a->matricula,'interno'=>$a->matricula_interna];$this->nuevos[$a->id]=$valores[$a->id]??($a->matricula??'');$this->quitar[$a->id]=false;} }
    public function abrirCaptura(?int $id=null): void { Gate::authorize('admin.administracion');$this->llenar($this->seleccionados($id)); }
    public function cancelarCaptura(): void { Gate::authorize('admin.administracion');$this->reset(['captura','nuevos','quitar','motivo','prevalidado','origen','mensaje']);$this->resetValidation(); }
    private function cambios(): array { $out=[];foreach($this->captura as $id=>$a){$nuevo=$this->nuevos[$id]??'';if(!is_string($nuevo))throw ValidationException::withMessages(['captura'=>'Valor inválido.']);$out[$id]=['anterior'=>$a['anterior'],'nuevo'=>!empty($this->quitar[$id])?null:(trim($nuevo)==='' && trim((string)$a['anterior'])===''?$a['anterior']:$nuevo)];}return $out; }
    public function validarCaptura(): void { Gate::authorize('admin.administracion');$this->prevalidado=false;$c=app(Captura::class)->vistaPrevia($this->cambios());$this->prevalidado=true;$this->mensaje=count($c).' cambio(s) validado(s). Confirma el motivo y guarda.'; }
    public function guardarCaptura(): void { Gate::authorize('admin.administracion');if(!$this->prevalidado)throw ValidationException::withMessages(['captura'=>'Valida antes de confirmar.']);$n=app(Captura::class)->guardar($this->cambios(),$this->motivo,$this->origen);$this->cancelarCaptura();$this->mensaje="$n matrícula(s) actualizada(s) con bitácora.";$this->seleccion=[];$this->dispatch('refreshHeader');$this->dispatch('refreshMatricula'); }
    public function importar(): void {
        Gate::authorize('admin.administracion');$this->validate(['archivo'=>'required|file|mimes:xlsx|max:2048']);
        $this->cancelarCaptura();
        $fail=fn($msg)=>ValidationException::withMessages(['archivo'=>$msg]);
        $book=null;
        try {
            $path=$this->archivo->getRealPath();$reader=IOFactory::createReader('Xlsx');
            $info=$reader->listWorksheetInfo($path);if(count($info)!==1||$info[0]['totalRows']>101||$info[0]['totalColumns']>3)throw $fail('Usa la plantilla: una hoja, tres columnas y hasta 100 alumnos.');
            $book=$reader->load($path);$sheet=$book->getSheet(0);
            if(array_map(fn($col)=>strtolower(trim((string)$sheet->getCell($col.'1')->getValue())),['A','B','C'])!==['tipo','identificador','matricula_seg'])throw $fail('Encabezados requeridos: tipo, identificador, matricula_seg.');
            $rows=collect();$vals=[];
            for($i=2;$i<=$sheet->getHighestDataRow();$i++){
                $cells=array_map(fn($col)=>$sheet->getCell($col.$i),['A','B','C']);$v=array_map(fn($cell)=>$cell->getValue(),$cells);
                if(!array_filter($v,fn($x)=>$x!==null&&$x!==''))continue;
                foreach($cells as $cell)if(!in_array($cell->getDataType(),[DataType::TYPE_STRING,DataType::TYPE_INLINE],true))throw $fail("Fila $i: todas las celdas deben ser texto, no números ni fórmulas.");
                [$tipo,$clave,$mat]=array_map(fn($x)=>trim((string)$x),$v);$tipo=strtoupper($tipo);
                if(!in_array($tipo,['CURP','INTERNO'],true)||$clave===''||!preg_match('/\A[0-9]{1,255}\z/',$mat))throw $fail("Fila $i: tipo CURP o INTERNO, identificador y matrícula numérica obligatorios.");
                $campo=$tipo==='CURP'?'CURP':'matricula_interna';$matches=Inscripcion::query()->whereRaw("UPPER(TRIM($campo)) = ?",[mb_strtoupper($clave)])->limit(2)->get();
                if($matches->count()!==1)throw $fail("Fila $i: identificador inexistente o ambiguo.");$a=$matches->first();
                if(isset($vals[$a->id]))throw $fail("Fila $i: alumno repetido en el archivo.");$rows->push($a);$vals[$a->id]=$mat;
            }
            if(!$vals)throw $fail('El archivo no contiene alumnos.');
            $this->llenar($rows,$vals,'importacion_excel');$this->reset('archivo');$this->validarCaptura();
        } catch(ValidationException $e){throw $e;}catch(\Throwable $e){report($e);throw $fail('No fue posible leer el XLSX. Usa la plantilla y guarda el archivo de nuevo.');}finally{if($book)$book->disconnectWorksheets();}
    }
    public function expedicion() { Gate::authorize('admin.administracion');$rows=$this->seleccionados();$gens=$rows->pluck('generacion_id')->unique();if($gens->count()!==1||!$gens->first())throw ValidationException::withMessages(['seleccion'=>'Expedición requiere una sola generación por solicitud.']);if($rows->contains(fn($a)=>!$a->faltante||$a->situacion==='baja'))throw ValidationException::withMessages(['seleccion'=>'Selecciona alumnos activos o egresados sin matrícula SEG.']);$gen=(int)$gens->first();$lic=$rows->pluck('licenciatura_id')->unique()->values()->all();$ids=$rows->pluck('id')->map(fn($id)=>(string)$id)->all();$permitidos=app(ExpedicionMatriculasService::class)->alumnos($gen,$lic,'todos','pendientes')->pluck('id')->map(fn($id)=>(string)$id)->all();if(array_diff($ids,$permitidos))throw ValidationException::withMessages(['seleccion'=>'Hay alumnos no elegibles en Expedición. Revisa sus asignaciones.']);session()->put('control_matriculas_expedicion',['generacion'=>$gen,'licenciaturas'=>$lic,'ids'=>$ids]);return redirect()->route('admin.control-matriculas.expedicion'); }
    public function verHistorial(int $id): void { Gate::authorize('admin.administracion');$this->historialId=$id; }
    public function cerrarHistorial(): void { Gate::authorize('admin.administracion');$this->historialId=null; }
    public function render() { Gate::authorize('admin.administracion');$s=app(Control::class);$f=$this->filtros();$base=$s->consulta($f);return view('livewire.admin.documentacion.control-matriculas',['resumen'=>$s->resumen($base),'alumnos'=>$s->ordenar($s->filtrar($base,$this->estado),$this->grupo)->paginate(25),'licenciaturas'=>DB::table('licenciaturas')->orderBy('nombre')->get(['id','nombre']),'modalidades'=>DB::table('modalidades')->orderBy('nombre')->get(['id','nombre']),'generacionesLista'=>DB::table('generaciones')->orderByDesc('generacion')->get(['id','generacion']),'cuatrimestres'=>DB::table('cuatrimestres')->orderBy('id')->get(['id','nombre_cuatrimestre']),'politica'=>$s->politica(),'filtrosExportacion'=>array_filter($f,fn($v)=>$v!==''),'historial'=>$this->historialId && Schema::hasTable('matricula_bitacoras')?MatriculaBitacora::where('inscripcion_id',$this->historialId)->with('usuario')->latest('id')->limit(100)->get():collect()]); }
}
