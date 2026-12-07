<?php
use App\Services\Matriculas\CapturaMatriculasService as Captura;
use App\Services\Matriculas\ControlMatriculasService as Control;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;

it('conserva ceros, permite intercambio y retiro, y rechaza duplicados y cambios concurrentes',function(){
    $s=new Captura();$r=collect([(object)['id'=>1,'matricula'=>'0001'],(object)['id'=>2,'matricula'=>'0002'],(object)['id'=>3,'matricula'=>null]])->keyBy('id');
    expect($s->revisar([3=>['anterior'=>null,'nuevo'=>'0003']],$r)[3]['nuevo'])->toBe('0003');
    expect($s->revisar([1=>['anterior'=>'0001','nuevo'=>'0002'],2=>['anterior'=>'0002','nuevo'=>'0001']],$r))->toHaveCount(2);
    expect($s->revisar([1=>['anterior'=>'0001','nuevo'=>null]],$r)[1]['nuevo'])->toBeNull();
    expect($s->revisar([3=>['anterior'=>null,'nuevo'=>null]],$r))->toBe([]);
    foreach([[3=>['anterior'=>null,'nuevo'=>'0001']],[1=>['anterior'=>'otro','nuevo'=>'0003']],[3=>['anterior'=>null,'nuevo'=>'']],[3=>['anterior'=>null,'nuevo'=>'ABC']],[3=>['anterior'=>null,'nuevo'=>str_repeat('1',256)]],[1=>['anterior'=>'0001','nuevo'=>'0005'],3=>['anterior'=>null,'nuevo'=>'0005']]] as $bad)expect(fn()=>$s->revisar($bad,$r))->toThrow(ValidationException::class);
});
it('protege todas las rutas y conserva las de folios',function(){foreach(['admin.control-matriculas','admin.control-matriculas.expedicion','admin.control-matriculas.plantilla','admin.control-matriculas.exportar','admin.control-folios','admin.control-folios.exportar'] as $name)expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain('auth','can:admin.administracion');});
it('clasifica por plazo y diagnostica duplicados contra bajas fuera del filtro',function(){
    config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);DB::purge('sqlite');Carbon::setTestNow('2026-12-07 10:00:00');
    try{
        DB::connection()->getPdo()->sqliteCreateFunction('regexp',fn($pattern,$value)=>$value===null?null:(int)preg_match('~'.$pattern.'~D',(string)$value),2);
        Schema::create('generaciones',function(Blueprint $t){$t->id();$t->string('generacion');});Schema::create('cuatrimestres',function(Blueprint $t){$t->id();$t->string('cuatrimestre');});Schema::create('periodos',function(Blueprint $t){$t->id();$t->integer('generacion_id');$t->integer('cuatrimestre_id');$t->date('termino_periodo')->nullable();});
        foreach(['licenciaturas','modalidades'] as $table){Schema::create($table,function(Blueprint $t){$t->id();$t->string('nombre');});DB::table($table)->insert(['id'=>1,'nombre'=>'Prueba']);}
        Schema::create('inscripciones',function(Blueprint $t){$t->id();foreach(['generacion_id','licenciatura_id','modalidad_id','cuatrimestre_id'] as $k)$t->integer($k);foreach(['nombre','apellido_paterno','apellido_materno','CURP','matricula','matricula_interna','status','egresado'] as $k)$t->string($k)->nullable();$t->dateTime('fecha_baja')->nullable();$t->timestamps();});
        DB::table('generaciones')->insert([['id'=>1,'generacion'=>'2026-2029'],['id'=>2,'generacion'=>'2021-2024'],['id'=>3,'generacion'=>'2023-2026']]);DB::table('cuatrimestres')->insert([['id'=>1,'cuatrimestre'=>'1'],['id'=>5,'cuatrimestre'=>'2'],['id'=>99,'cuatrimestre'=>'9']]);DB::table('periodos')->insert(['generacion_id'=>3,'cuatrimestre_id'=>99,'termino_periodo'=>'2026-12-18']);
        $b=['generacion_id'=>1,'licenciatura_id'=>1,'modalidad_id'=>1,'cuatrimestre_id'=>1,'nombre'=>'Ana','apellido_paterno'=>'Prueba','CURP'=>null,'matricula'=>null,'matricula_interna'=>'INT00001','status'=>'true','egresado'=>'false','fecha_baja'=>null,'created_at'=>'2026-11-01'];
        DB::table('inscripciones')->insert([[...$b,'id'=>1],[...$b,'id'=>2,'cuatrimestre_id'=>5],[...$b,'id'=>3,'generacion_id'=>2],[...$b,'id'=>4,'egresado'=>'true','status'=>'false'],[...$b,'id'=>5,'matricula'=>'0001','CURP'=>'ABC','matricula_interna'=>null],[...$b,'id'=>6,'matricula'=>'0001','CURP'=>' abc ','status'=>'false'],[...$b,'id'=>7,'matricula'=>'ABC'],[...$b,'id'=>8,'matricula'=>'0002','generacion_id'=>3]]);
        $s=new Control();$r=$s->resumen($s->consulta());expect($r['todos'])->toBe(7)->and($r['prioritaria'])->toBe(3)->and($r['pendiente'])->toBe(1)->and($r['duplicada'])->toBe(1)->and($r['curp_duplicada'])->toBe(1)->and($r['formato'])->toBe(1)->and($r['sin_interno'])->toBe(1)->and($r['valida'])->toBe(1);
        expect($s->consulta(['generaciones'=>'proxima'])->pluck('id')->map(fn($id)=>(int)$id)->all())->toBe([8]);expect($s->resumen($s->consulta(['bajas'=>'incluir']))['duplicada'])->toBe(2);
        Schema::create('control_matriculas_config',function(Blueprint $t){$t->id();$t->string('modo');$t->integer('plazo');$t->integer('proximos');});DB::table('control_matriculas_config')->insert(['id'=>1,'modo'=>'dias','plazo'=>30,'proximos'=>90]);expect($s->resumen($s->consulta())['prioritaria'])->toBe(4);
    }finally{Carbon::setTestNow();DB::purge('sqlite');}
});
