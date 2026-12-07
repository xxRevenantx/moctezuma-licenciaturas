<?php
namespace App\Services\Matriculas;
use App\Models\Inscripcion;
use App\Services\MatriculaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CapturaMatriculasService
{
    private function error(string $msg): never { throw ValidationException::withMessages(['captura'=>$msg]); }
    public function revisar(array $cambios, $registros): array
    {
        if (!$cambios || count($cambios)>100) $this->error('Selecciona entre 1 y 100 alumnos.');
        $finales=[]; $modificados=[];
        foreach($registros as $a) $finales[$a->id]=trim((string)$a->matricula);
        foreach($cambios as $id=>$c) {
            $a=$registros->get($id);
            if(!$a || $a->matricula !== $c['anterior']) $this->error("Registro #$id modificado por otro proceso. Abre una nueva captura.");
            if($a->matricula === $c['nuevo']) continue;
            $nuevo=$c['nuevo']===null?null:trim($c['nuevo']);
            if($nuevo!==null && (strlen($nuevo)>255 || !preg_match('/\A[0-9]+\z/',$nuevo))) $this->error("Matrícula #$id inválida: solo dígitos, hasta 255. Para quitarla usa la opción explícita.");
            if($a->matricula === $nuevo) continue;
            $finales[$id]=$nuevo??'';
            $modificados[$id]=['anterior'=>$a->matricula,'nuevo'=>$nuevo];
        }
        $conteos=array_count_values(array_filter($finales,fn($v)=>$v!==''));
        foreach($modificados as $id=>$c) if($c['nuevo']!==null && ($conteos[$c['nuevo']]??0)>1) $this->error("Matrícula {$c['nuevo']} duplicada (registro #$id). Incluye bajas e históricos.");
        return $modificados;
    }
    public function vistaPrevia(array $cambios): array
    {
        Gate::authorize('admin.administracion');
        return $this->revisar($cambios,Inscripcion::query()->get(['id','matricula'])->keyBy('id'));
    }
    public function guardar(array $cambios,string $motivo,string $origen): int
    {
        Gate::authorize('admin.administracion');
        $motivo=trim($motivo);
        if(mb_strlen($motivo)<5 || mb_strlen($motivo)>500) $this->error('Indica un motivo de 5 a 500 caracteres.');
        if(!Schema::hasTable('matricula_bitacoras')) $this->error('La bitácora no está instalada. Ejecuta las migraciones antes de guardar.');
        return DB::transaction(function()use($cambios,$motivo,$origen){
            $registros=Inscripcion::query()->orderBy('id')->lockForUpdate()->get(['id','matricula'])->keyBy('id');
            $modificados=$this->revisar($cambios,$registros);
            // Libera las claves anteriores dentro de la transacción para soportar intercambios con índice UNIQUE.
            if($modificados) DB::table('inscripciones')->whereIn('id',array_keys($modificados))->update(['matricula'=>null]);
            foreach($modificados as $id=>$c){
                $a=$registros->get($id);
                DB::table('inscripciones')->where('id',$id)->update(['matricula'=>$c['nuevo'],'updated_at'=>now()]);
                $accion=$c['nuevo']===null?'retiro_seg':(trim((string)$c['anterior'])===''?'registro_seg':'correccion_seg');
                if(!app(MatriculaService::class)->registrarCambio($a,$accion,$c['anterior'],$c['nuevo'],['origen'=>$origen,'tipo_identificador'=>'matricula_seg','motivo'=>$motivo])) $this->error('No se pudo registrar la bitácora.');
            }
            return count($modificados);
        },3);
    }
}
