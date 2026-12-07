<?php

namespace App\Services\Matriculas;

use App\Services\ControlFoliosService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ControlMatriculasService
{
    public const ESTADOS = ['todos'=>'Todos','valida'=>'SEG válida','faltante'=>'Sin matrícula SEG','prioritaria'=>'Alerta prioritaria','pendiente'=>'Pendiente SEG','formato'=>'Formato incorrecto','duplicada'=>'SEG duplicada','sin_interno'=>'Sin control interno','curp_duplicada'=>'CURP duplicada','revision'=>'Plazo por verificar'];
    public const GENERACIONES = ['todos'=>'Todas','vigente'=>'Vigentes','proxima'=>'Próximas a concluir','concluida'=>'Concluidas','revision'=>'Por verificar'];
    public const GRUPOS = ['ninguno'=>'Sin agrupación','licenciatura'=>'Licenciatura','modalidad'=>'Modalidad','generacion'=>'Generación'];

    public function politica(): array
    {
        $row = Schema::hasTable('control_matriculas_config') ? DB::table('control_matriculas_config')->where('id',1)->first() : null;
        return ['modo'=>$row->modo ?? 'cuatrimestre','plazo'=>(int)($row->plazo ?? 2),'proximos'=>(int)($row->proximos ?? 90)];
    }

    private function duplicados(string $campo): Builder
    {
        return DB::table('inscripciones')->whereRaw("TRIM(COALESCE($campo,'')) <> ''")
            ->selectRaw("UPPER(TRIM($campo)) as clave, COUNT(*) as cantidad")
            ->groupByRaw("UPPER(TRIM($campo))")->havingRaw('COUNT(*) > 1');
    }

    public function consulta(array $f = []): Builder
    {
        $politica = $this->politica();
        $hoy = now()->toDateString();
        $limite = now()->addDays($politica['proximos'])->toDateString();
        $cal = app(ControlFoliosService::class)->calendario();
        $clas = ['concluida'=>[], 'vigente'=>[], 'proxima'=>[]];
        foreach ($cal as $id=>$g) {
            if ($g['estado']==='vencido') $clas['concluida'][]=$id;
            elseif ($g['estado']==='pendiente') $clas[$g['termino'] && $g['termino'] <= $limite ? 'proxima':'vigente'][]=$id;
        }
        $in = fn($a)=>$a ? implode(',',array_fill(0,count($a),'?')):'NULL';
        $gen = "CASE WHEN i.generacion_id IN ({$in($clas['concluida'])}) THEN 'concluida' WHEN i.generacion_id IN ({$in($clas['proxima'])}) THEN 'proxima' WHEN i.generacion_id IN ({$in($clas['vigente'])}) THEN 'vigente' ELSE 'revision' END";
        $falta = "TRIM(COALESCE(i.matricula,'')) = ''";
        $plazo = $politica['modo']==='dias' ? 'DATE(i.created_at) <= ?' : 'CAST(c.cuatrimestre AS UNSIGNED) >= ?';
        $valor = $politica['modo']==='dias' ? now()->subDays($politica['plazo'])->toDateString() : $politica['plazo'];
        $conocido = $politica['modo']==='dias' ? 'i.created_at IS NOT NULL' : "c.cuatrimestre REGEXP '^[1-9][0-9]*$'";
        $base = DB::table('inscripciones as i')
            ->leftJoinSub($this->duplicados('matricula'),'d',fn($j)=>$j->on(DB::raw('UPPER(TRIM(i.matricula))'),'=','d.clave'))
            ->leftJoinSub($this->duplicados('CURP'),'u',fn($j)=>$j->on(DB::raw('UPPER(TRIM(i.CURP))'),'=','u.clave'))
            ->leftJoin('generaciones as g','g.id','=','i.generacion_id')->leftJoin('licenciaturas as l','l.id','=','i.licenciatura_id')
            ->leftJoin('modalidades as m','m.id','=','i.modalidad_id')->leftJoin('cuatrimestres as c','c.id','=','i.cuatrimestre_id')
            ->select(['i.id','i.nombre','i.apellido_paterno','i.apellido_materno','i.CURP as curp','i.matricula','i.matricula_interna','i.generacion_id','i.licenciatura_id','i.modalidad_id','i.cuatrimestre_id','i.created_at','g.generacion','l.nombre as licenciatura','m.nombre as modalidad','c.cuatrimestre'])
            ->selectRaw("CASE WHEN i.fecha_baja IS NOT NULL OR (i.status='false' AND COALESCE(i.egresado,'false') <> 'true') THEN 'baja' WHEN i.egresado='true' THEN 'egresado' ELSE 'activo' END as situacion")
            ->selectRaw($gen.' as estado_generacion',[...$clas['concluida'],...$clas['proxima'],...$clas['vigente']])
            ->selectRaw("CASE WHEN $falta THEN 1 ELSE 0 END as faltante, CASE WHEN NOT ($falta) AND TRIM(i.matricula) NOT REGEXP '^[0-9]+$' THEN 1 ELSE 0 END as formato")
            ->selectRaw("CASE WHEN d.cantidad > 1 THEN 1 ELSE 0 END as duplicada, CASE WHEN u.cantidad > 1 THEN 1 ELSE 0 END as curp_duplicada, CASE WHEN TRIM(COALESCE(i.matricula_interna,''))='' THEN 1 ELSE 0 END as sin_interno")
            ->selectRaw("CASE WHEN ($falta) AND (i.egresado='true' OR i.generacion_id IN ({$in($clas['concluida'])}) OR ($plazo)) THEN 1 ELSE 0 END as prioritaria",[...$clas['concluida'],$valor])
            ->selectRaw("CASE WHEN ($conocido) THEN 1 ELSE 0 END as plazo_conocido");
        foreach (['licenciatura_id','modalidad_id','generacion_id','cuatrimestre_id'] as $k) if (!empty($f[$k]) && ctype_digit((string)$f[$k])) $base->where('i.'.$k,(int)$f[$k]);
        foreach (array_slice(preg_split('/\s+/u',trim((string)($f['search']??'')),-1,PREG_SPLIT_NO_EMPTY)?:[],0,8) as $word) {
            $base->where(function($q)use($word){foreach(['nombre','apellido_paterno','apellido_materno','CURP','matricula','matricula_interna'] as $k)$q->orWhere('i.'.$k,'like','%'.$word.'%');});
        }
        $q=DB::query()->fromSub($base,'mats')->select('*')
            ->selectRaw('CASE WHEN faltante=0 AND formato=0 AND duplicada=0 THEN 1 ELSE 0 END as valida, CASE WHEN faltante=1 AND prioritaria=0 AND plazo_conocido=1 THEN 1 ELSE 0 END as pendiente, CASE WHEN faltante=1 AND prioritaria=0 AND plazo_conocido=0 THEN 1 ELSE 0 END as revision');
        if (($f['bajas']??'excluir')==='solo') $q->where('situacion','baja');
        elseif (($f['bajas']??'excluir')!=='incluir') $q->where('situacion','<>','baja');
        if (isset(self::GENERACIONES[$f['generaciones']??'']) && $f['generaciones']!=='todos') $q->where('estado_generacion',$f['generaciones']);
        return DB::query()->fromSub($q,'control');
    }
    public function filtrar(Builder $q,string $estado): Builder { return isset(self::ESTADOS[$estado]) && $estado!=='todos' ? $q->where($estado,1):$q; }
    public function resumen(Builder $q): array
    {
        $q=(clone $q)->selectRaw('COUNT(*) as todos');
        foreach(array_keys(self::ESTADOS) as $k) if($k!=='todos') $q->selectRaw("COALESCE(SUM($k),0) as $k");
        $q->selectRaw('COALESCE(SUM(CASE WHEN prioritaria=1 OR duplicada=1 OR formato=1 OR sin_interno=1 OR curp_duplicada=1 THEN 1 ELSE 0 END),0) as alertas');
        $r=array_map('intval',(array)$q->first());
        $r['avance']=$r['todos'] ? round(100*$r['valida']/$r['todos'],1):0;
        return $r;
    }
    public function ordenar(Builder $q,string $grupo='ninguno'): Builder
    {
        if(isset(self::GRUPOS[$grupo]) && $grupo!=='ninguno') $q->orderBy($grupo);
        return $q->orderByDesc('prioritaria')->orderByDesc('duplicada')->orderByDesc('formato')->orderBy('apellido_paterno')->orderBy('apellido_materno')->orderBy('nombre')->orderBy('id');
    }
    public static function diagnosticos(object $a): string
    {
        $labels=[]; foreach(self::ESTADOS as $k=>$label) if($k!=='todos' && $k!=='faltante' && !empty($a->$k)) $labels[]=$label;
        return implode(' · ',$labels) ?: 'Sin matrícula SEG';
    }
}
