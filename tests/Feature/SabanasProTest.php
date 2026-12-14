<?php

use App\Exports\SabanaExport;
use App\Livewire\Admin\Documentacion\Sabanas;
use App\Services\Documentacion\SabanasService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    $pdo = DB::connection()->getPdo();
    $pdo->sqliteCreateFunction('regexp', fn ($p, $v) => $v === null ? null : (int) preg_match('~'.$p.'~D', (string) $v), 2);
    $pdo->sqliteCreateFunction('truncate', fn ($v, $d) => $v === null ? null : floor($v * 10 ** $d) / 10 ** $d, 2);
    Schema::create('licenciaturas', function (Blueprint $t) { $t->id(); $t->string('nombre'); $t->string('RVOE')->nullable(); });
    Schema::create('generaciones', function (Blueprint $t) { $t->id(); $t->string('generacion'); });
    Schema::create('inscripciones', function (Blueprint $t) {
        $t->id(); $t->integer('licenciatura_id'); $t->integer('generacion_id'); $t->integer('orden')->nullable();
        foreach (['nombre','apellido_paterno','apellido_materno','matricula','matricula_interna','folio','CURP','status','egresado'] as $field) { $t->string($field)->nullable(); }
    });
    Schema::create('calificaciones', function (Blueprint $t) {
        $t->id(); foreach (['alumno_id','licenciatura_id','generacion_id','asignacion_materia_id'] as $field) { $t->integer($field); }
        $t->string('calificacion')->nullable();
    });
    Schema::create('materias', function (Blueprint $t) { $t->id(); $t->integer('licenciatura_id'); $t->string('creditos'); });
    Schema::create('asignacion_materias', function (Blueprint $t) { $t->id(); $t->integer('materia_id'); });
    DB::table('licenciaturas')->insert([['id'=>1,'nombre'=>'Administración','RVOE'=>'R1'],['id'=>2,'nombre'=>'Derecho','RVOE'=>'R2'],['id'=>3,'nombre'=>'Otra','RVOE'=>null]]);
    DB::table('generaciones')->insert([['id'=>1,'generacion'=>'2023-2026'],['id'=>2,'generacion'=>'2024-2027']]);
    $base = ['apellido_paterno'=>'Pérez','apellido_materno'=>'López','matricula'=>'00123','matricula_interna'=>'INT00001','status'=>'true','egresado'=>'true'];
    foreach ([[1,1,1,'Ana','003'],[2,1,2,'Bruno','001'],[3,2,1,'Carla','002'],[4,2,2,'Daniel','004'],[5,1,1,'Baja','005'],[6,3,1,'SinRvoe','006'],[7,1,1,'SinMatricula','007']] as [$id,$l,$g,$n,$f]) {
        DB::table('inscripciones')->insert([...$base,'id'=>$id,'nombre'=>$n,'licenciatura_id'=>$l,'generacion_id'=>$g,'folio'=>$f,'status'=>$id===5?'false':'true','matricula'=>$id===7?'INT123':'00123']);
    }
    DB::table('materias')->insert([['id'=>1,'licenciatura_id'=>1,'creditos'=>'6'],['id'=>2,'licenciatura_id'=>1,'creditos'=>'8'],['id'=>3,'licenciatura_id'=>2,'creditos'=>'10']]);
    DB::table('asignacion_materias')->insert([['id'=>1,'materia_id'=>1],['id'=>2,'materia_id'=>2],['id'=>3,'materia_id'=>3]]);
    foreach ([[1,1,1,1,'8.9'],[1,1,1,2,'9.0'],[1,1,1,3,'NP'],[1,1,2,1,'0'],[1,2,1,3,'0'],[2,1,2,1,'0']] as [$a,$l,$g,$m,$c]) {
        DB::table('calificaciones')->insert(['alumno_id'=>$a,'licenciatura_id'=>$l,'generacion_id'=>$g,'asignacion_materia_id'=>$m,'calificacion'=>$c]);
    }
});

afterEach(function () { DB::purge('sqlite'); });

it('cruza filtros, conserva el orden por folio y no incluye inscripciones no elegibles', function () {
    $s = app(SabanasService::class);
    foreach ([
        [[], [2,3,1,4]], [['licenciatura_ids'=>[1]], [2,1]], [['generacion_ids'=>[1]], [3,1]],
        [['licenciatura_ids'=>[1,2],'generacion_ids'=>[2]], [2,4]], [['alumno_ids'=>[1,4]], [1,4]], [['alumno_ids'=>[]], []],
    ] as [$filters,$expected]) {
        expect($s->consulta($filters)->get()->pluck('id')->all())->toBe($expected);
    }
    expect($s->consulta([], 'Pérez Ana')->get()->pluck('id')->all())->toBe([1]);
    expect($s->consulta([], '004')->get()->pluck('id')->all())->toBe([4]);
});

it('no mezcla calificaciones y conserva las 19 columnas y los créditos del plan', function () {
    $s = app(SabanasService::class);
    $rows = $s->reporte(['modo'=>'todos'])->keyBy('id');
    expect((float) $rows[1]->promedio_final)->toBe(8.9)->and((int) $rows[1]->total_materias)->toBe(2)
        ->and((int) $rows[1]->total_creditos_licenciatura)->toBe(14)->and($rows[4]->promedio_final)->toBeNull();
    $export = new SabanaExport(collect([$rows[1], $rows[4]]));
    expect($export->headings())->toHaveCount(19)->and(array_keys($export->collection()->first()))->toBe($export->headings());
    expect($export->collection()->first()['Creditos'])->toBe(14)->and($export->collection()->last()['Promedio'])->toBe(0.0);
});

it('rechaza selecciones vacías, duplicadas o con alumnos no elegibles', function () {
    $s = app(SabanasService::class);
    foreach ([['modo'=>'filtros'],['modo'=>'alumnos','alumno_ids'=>[]],['modo'=>'alumnos','alumno_ids'=>[1,1]],['modo'=>'alumnos','alumno_ids'=>[1,5]],['modo'=>'alumnos','alumno_ids'=>[6]],['modo'=>'alumnos','alumno_ids'=>[7]],['modo'=>'alumnos','alumno_ids'=>[999]],['modo'=>'todos','generacion_ids'=>[1]]] as $f) {
        expect(fn () => $s->reporte($f))->toThrow(ValidationException::class);
    }
});

it('mantiene selección entre grupos y exporta exclusivamente los alumnos marcados', function () {
    Gate::define('admin.administracion', fn () => true);
    $user = new User(); $user->id = 1;
    $this->actingAs($user);
    Excel::fake();
    Livewire::test(Sabanas::class)->set('modo','alumnos')->set('licenciaturaIds',['1'])->set('alumnoIds',['1'])
        ->set('licenciaturaIds',['2'])->set('busqueda','Daniel')->call('seleccionarResultados')
        ->assertSet('alumnoIds',['1','4'])->set('soloSeleccionados',true)->assertSee('Ana')->assertSee('Daniel')
        ->call('exportarSabanas')->assertHasNoErrors()->call('limpiar')->assertSet('alumnoIds',[]);
    Excel::matchByRegex();
    Excel::assertDownloaded('/^SABANA_CERTIFICADOS_ALUMNOS_.*\.xlsx$/', fn ($export) => $export->collection()->pluck('Nombre')->all() === ['Ana','Daniel']);
});
