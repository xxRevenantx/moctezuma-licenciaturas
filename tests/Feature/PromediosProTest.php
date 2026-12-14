<?php

use App\Livewire\Admin\Documentacion\Promedios;
use Illuminate\Foundation\Auth\User;
use App\Services\Documentacion\DocumentacionExportService;
use App\Services\Documentacion\PromediosService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    $pdo = DB::connection()->getPdo();
    $pdo->sqliteCreateFunction('regexp', fn ($pattern, $value) => $value === null ? null : (int) preg_match('~'.$pattern.'~D', (string) $value), 2);
    $pdo->sqliteCreateFunction('truncate', fn ($value, $decimals) => $value === null ? null : floor($value * 10 ** $decimals) / 10 ** $decimals, 2);
    Schema::create('licenciaturas', function (Blueprint $t) { $t->id(); $t->string('nombre'); $t->string('imagen')->nullable(); });
    Schema::create('generaciones', function (Blueprint $t) { $t->id(); $t->string('generacion'); });
    Schema::create('escuelas', function (Blueprint $t) { $t->id(); $t->string('nombre'); });
    Schema::create('dashboards', function (Blueprint $t) { $t->id(); });
    Schema::create('inscripciones', function (Blueprint $t) {
        $t->id(); $t->integer('licenciatura_id'); $t->integer('generacion_id');
        foreach (['nombre', 'apellido_paterno', 'apellido_materno', 'matricula', 'matricula_interna', 'status'] as $field) { $t->string($field)->nullable(); }
    });
    Schema::create('calificaciones', function (Blueprint $t) {
        $t->id();
        foreach (['alumno_id', 'licenciatura_id', 'generacion_id', 'asignacion_materia_id'] as $field) { $t->integer($field); }
        $t->string('calificacion')->nullable();
    });
    DB::table('licenciaturas')->insert([['id'=>1,'nombre'=>'Administración'],['id'=>2,'nombre'=>'Derecho']]);
    DB::table('generaciones')->insert([['id'=>1,'generacion'=>'2023-2026'],['id'=>2,'generacion'=>'2024-2027']]);
    $base = ['apellido_paterno'=>'Pérez','apellido_materno'=>'López','matricula'=>null,'matricula_interna'=>'INT00001','status'=>'true'];
    DB::table('inscripciones')->insert([
        [...$base,'id'=>1,'nombre'=>'Ana','licenciatura_id'=>1,'generacion_id'=>1],
        [...$base,'id'=>2,'nombre'=>'Bruno','licenciatura_id'=>1,'generacion_id'=>2],
        [...$base,'id'=>3,'nombre'=>'Carla','licenciatura_id'=>2,'generacion_id'=>1],
        [...$base,'id'=>4,'nombre'=>'Daniel','licenciatura_id'=>2,'generacion_id'=>2],
        [...$base,'id'=>5,'nombre'=>'Elena','licenciatura_id'=>1,'generacion_id'=>1,'status'=>'false'],
    ]);
    foreach ([[1,1,1,1,'8.9'],[1,1,1,2,'9.0'],[1,1,1,3,'NP'],[1,1,1,4,'9x5'],[1,1,2,5,'0'],[1,2,1,6,'0'],[2,1,2,1,'0'],[3,2,1,1,'10']] as [$a,$l,$g,$m,$c]) {
        DB::table('calificaciones')->insert(['alumno_id'=>$a,'licenciatura_id'=>$l,'generacion_id'=>$g,'asignacion_materia_id'=>$m,'calificacion'=>$c]);
    }
});

afterEach(function () { DB::purge('sqlite'); });

it('combina filtros con unión dentro de cada categoría e intersección entre categorías', function () {
    $s = app(PromediosService::class);
    foreach ([
        [['licenciatura_ids'=>[1]], [1,2]],
        [['generacion_ids'=>[1]], [1,3]],
        [['licenciatura_ids'=>[1,2],'generacion_ids'=>[2]], [2,4]],
        [['licenciatura_ids'=>[1],'generacion_ids'=>[1,2]], [1,2]],
        [[], [1,2,3,4]],
        [['alumno_ids'=>[1,4]], [1,4]],
        [['alumno_ids'=>[]], []],
    ] as [$filters,$expected]) {
        expect($s->consulta($filters)->get()->pluck('id')->all())->toBe($expected);
    }
});

it('conserva el truncado, distingue cero de ausencia de notas y excluye calificaciones ajenas al grupo', function () {
    $s = app(PromediosService::class);
    $rows = $s->consulta([])->get()->keyBy('id');
    expect((float) $rows[1]->promedio_final)->toBe(8.9)
        ->and((int) $rows[1]->total_materias)->toBe(2)
        ->and((float) $rows[2]->promedio_final)->toBe(0.0)
        ->and($rows[4]->promedio_final)->toBeNull();
    expect($s->consulta([], 'Pérez Ana')->get()->pluck('id')->all())->toBe([1]);
});

it('agrupa una selección de alumnos de distintas licenciaturas y generaciones sin duplicarlos', function () {
    $s = app(PromediosService::class);
    $data = $s->reporte($s->validarFiltros(['modo'=>'alumnos','alumno_ids'=>[1,4]]));
    expect($data['total'])->toBe(2)->and($data['conPromedio'])->toBe(1)->and($data['grupos'])->toHaveCount(2);
    expect($data['grupos']->flatMap(fn ($g) => $g['alumnos'])->pluck('id')->all())->toBe([1,4]);
});

it('rechaza selecciones vacías, duplicadas, bajas, inexistentes o ambiguas', function () {
    $s = app(PromediosService::class);
    foreach ([
        ['modo'=>'filtros'], ['modo'=>'alumnos','alumno_ids'=>[]], ['modo'=>'alumnos','alumno_ids'=>[1,1]],
        ['modo'=>'alumnos','alumno_ids'=>[5]], ['modo'=>'alumnos','alumno_ids'=>[999]],
        ['modo'=>'filtros','licenciatura_ids'=>[999]], ['modo'=>'filtros','generacion_ids'=>[[1]]],
        ['modo'=>'todos','generacion_ids'=>[1]], ['modo'=>'alumnos','alumno_ids'=>[1],'licenciatura_ids'=>[1]],
    ] as $bad) { expect(fn () => $s->validarFiltros($bad))->toThrow(HttpException::class); }
});

it('mantiene las rutas anteriores GET, agrega POST y conserva permisos', function () {
    foreach (['admin.pdf.documentacion.promedios','admin.word.documentacion.promedios'] as $name) {
        $route = Route::getRoutes()->getByName($name);
        expect($route->methods())->toContain('GET','POST')->and($route->gatherMiddleware())->toContain('auth','can:admin.administracion');
    }
    $s = app(PromediosService::class);
    expect(app(DocumentacionExportService::class)->promedios(1, 1)['alumnos']->pluck('id')->all())->toBe([1]);
    $legacy = $s->filtrosSolicitud(Request::create('/promedios','GET',['licenciatura_id'=>1,'generacion_id'=>1]));
    expect($s->reporte($legacy)['total'])->toBe(1);
    $new = $s->filtrosSolicitud(Request::create('/promedios','POST',['seleccion'=>json_encode(['modo'=>'alumnos','alumno_ids'=>[1,4]])]));
    expect($s->reporte($new)['total'])->toBe(2);
});

it('conserva los alumnos marcados al cambiar filtros y permite revisar la selección completa', function () {
    Gate::define('admin.administracion', fn () => true);
    $user = new User(); $user->id = 1;
    $this->actingAs($user);
    Livewire::test(Promedios::class)->set('modo','alumnos')
        ->set('licenciaturaIds',['1'])->set('alumnoIds',['1'])
        ->set('licenciaturaIds',['2'])->set('busqueda','Daniel')->call('seleccionarPagina')
        ->assertSet('alumnoIds',['1','4'])->set('soloSeleccionados',true)
        ->assertSee('Ana')->assertSee('Daniel')->call('limpiar')
        ->assertSet('alumnoIds',[])->assertSet('modo','filtros');
});
