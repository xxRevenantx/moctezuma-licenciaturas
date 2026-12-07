<?php

use App\Services\ControlFoliosService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

it('prioriza el cierre real y no presupone fecha para el año en curso', function () {
    $hoy = '2026-12-07';
    expect(ControlFoliosService::estadoGeneracion('2023-2026', '2026-08-31', $hoy))->toBe('vencido')
        ->and(ControlFoliosService::estadoGeneracion('2023-2026', '2026-12-07', $hoy))->toBe('pendiente')
        ->and(ControlFoliosService::estadoGeneracion('2021-2024', '2027-01-01', $hoy))->toBe('pendiente')
        ->and(ControlFoliosService::estadoGeneracion('2021-2024', null, $hoy))->toBe('vencido')
        ->and(ControlFoliosService::estadoGeneracion('2023-2026 A', null, $hoy))->toBe('revision')
        ->and(ControlFoliosService::estadoGeneracion('2024-2027', null, $hoy))->toBe('pendiente')
        ->and(ControlFoliosService::estadoGeneracion('Sin fecha', '0000-00-00', $hoy))->toBe('revision');
});

it('cuenta y filtra los mismos estados incluyendo generaciones antiguas y excluyendo bajas', function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    Carbon::setTestNow('2026-12-07 10:00:00');
    try {
        Schema::create('generaciones', function (Blueprint $t) { $t->id(); $t->string('generacion'); $t->string('activa'); });
        Schema::create('cuatrimestres', function (Blueprint $t) { $t->id(); $t->string('cuatrimestre'); });
        Schema::create('periodos', function (Blueprint $t) { $t->id(); $t->integer('generacion_id'); $t->integer('cuatrimestre_id'); $t->date('termino_periodo')->nullable(); });
        foreach (['licenciaturas', 'modalidades'] as $tabla) {
            Schema::create($tabla, function (Blueprint $t) { $t->id(); $t->string('nombre'); });
            DB::table($tabla)->insert(['id'=>1,'nombre'=>'Prueba']);
        }
        Schema::create('inscripciones', function (Blueprint $t) {
            $t->id(); $t->integer('generacion_id'); $t->integer('licenciatura_id'); $t->integer('modalidad_id');
            foreach (['nombre','apellido_paterno','apellido_materno','matricula','matricula_interna','folio'] as $campo) $t->string($campo)->nullable();
            $t->string('status'); $t->string('egresado'); $t->dateTime('fecha_baja')->nullable();
        });
        DB::table('generaciones')->insert([
            ['id'=>1,'generacion'=>'2021-2024','activa'=>'false'],
            ['id'=>2,'generacion'=>'2023-2026','activa'=>'true'],
            ['id'=>3,'generacion'=>'2024-2027','activa'=>'true'],
            ['id'=>4,'generacion'=>'2023-2026 B','activa'=>'true'],
            ['id'=>5,'generacion'=>'2021-2024 B','activa'=>'false'],
        ]);
        DB::table('cuatrimestres')->insert([['id'=>99,'cuatrimestre'=>'9'],['id'=>9,'cuatrimestre'=>'8']]);
        DB::table('periodos')->insert([
            ['generacion_id'=>2,'cuatrimestre_id'=>99,'termino_periodo'=>'2026-08-31'],
            ['generacion_id'=>2,'cuatrimestre_id'=>99,'termino_periodo'=>'2026-09-01'],
            ['generacion_id'=>4,'cuatrimestre_id'=>9,'termino_periodo'=>'2026-08-31'],
            ['generacion_id'=>5,'cuatrimestre_id'=>99,'termino_periodo'=>'2027-01-01'],
        ]);
        $base = ['licenciatura_id'=>1,'modalidad_id'=>1,'nombre'=>'Ana','apellido_paterno'=>'García','folio'=>null,'status'=>'true','egresado'=>'false','fecha_baja'=>null];
        DB::table('inscripciones')->insert([
            [...$base,'id'=>1,'generacion_id'=>1],
            [...$base,'id'=>2,'generacion_id'=>2,'folio'=>'   '],
            [...$base,'id'=>3,'generacion_id'=>3],
            [...$base,'id'=>4,'generacion_id'=>4],
            [...$base,'id'=>5,'generacion_id'=>5],
            [...$base,'id'=>6,'generacion_id'=>3,'egresado'=>'true','status'=>'false'],
            [...$base,'id'=>7,'generacion_id'=>1,'folio'=>'000001'],
            [...$base,'id'=>8,'generacion_id'=>1,'status'=>'false'],
            [...$base,'id'=>9,'generacion_id'=>1,'fecha_baja'=>'2025-01-01'],
        ]);
        $service = app(ControlFoliosService::class);
        $calendario = $service->calendario();
        expect($calendario[2]['termino'])->toBe('2026-09-01');
        $consulta = $service->consulta($calendario);
        expect($service->resumenGlobal())->toBe(['vencido'=>3,'pendiente'=>2,'revision'=>1,'registrado'=>1,'duplicado'=>0,'faltantes'=>6,'todos'=>7]);
        expect($service->filtrarEstado(clone $consulta, 'vencido')->orderBy('id')->pluck('id')->map(fn($id)=>(int)$id)->all())->toBe([1,2,6]);
        expect($service->filtrarEstado(clone $consulta, 'faltantes')->count())->toBe(6);
        expect($service->resumen($service->consulta($calendario, ['generacion_id'=>'2','search'=>'Ana García']))['vencido'])->toBe(1);
        // Duplicado institucional contra una baja fuera de la generación filtrada.
        DB::table('inscripciones')->where('id', 9)->update(['folio'=>' 000001 ']);
        DB::table('inscripciones')->where('id', 9)->update(['generacion_id'=>5]);
        expect($service->resumenGlobal()['duplicado'])->toBe(1);
        expect($service->filtrarEstado($service->consulta($calendario, ['generacion_id'=>'1']), 'duplicado')->pluck('id')->map(fn($id)=>(int)$id)->all())->toBe([7]);
        expect($service->filtrarEstado($service->consulta($calendario), 'faltantes')->count())->toBe(6);
        expect($service->resumen($service->consulta($calendario, ['bajas'=>'incluir']))['duplicado'])->toBe(2);
        expect($service->consulta($calendario, ['bajas'=>'solo'])->orderBy('id')->pluck('id')->map(fn($id)=>(int)$id)->all())->toBe([8,9]);
        expect($service->resumen($service->consulta($calendario, ['bajas'=>'incluir']))['todos'])->toBe(9);
    } finally {
        Carbon::setTestNow();
        DB::purge('sqlite');
    }
});

it('protege la ruta del control de folios con autenticación y permiso administrativo', function () {
    $ruta = Route::getRoutes()->getByName('admin.control-folios');
    expect($ruta)->not->toBeNull()->and($ruta->gatherMiddleware())->toContain('auth', 'can:admin.administracion');
});


it('valida y guarda lotes atomicos, conserva ceros y rechaza cambios concurrentes', function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    try {
        Schema::create('inscripciones', function (Blueprint $t) { $t->id(); $t->string('folio', 10)->nullable(); $t->timestamps(); });
        DB::table('inscripciones')->insert([['id'=>1,'folio'=>null], ['id'=>2,'folio'=>'0001'], ['id'=>3,'folio'=>null]]);
        $service = app(\App\Services\CapturaFoliosService::class);
        expect($service->guardar([1=>['anterior'=>null,'nuevo'=>' 00ab ']]))->toBe(1);
        expect(DB::table('inscripciones')->where('id',1)->value('folio'))->toBe('00AB');
        expect(fn()=> $service->guardar([1=>['anterior'=>'00AB','nuevo'=>'0005'],3=>['anterior'=>null,'nuevo'=>'0001']]))->toThrow(\Illuminate\Validation\ValidationException::class);
        expect(DB::table('inscripciones')->where('id',1)->value('folio'))->toBe('00AB');
        expect(DB::table('inscripciones')->where('id',3)->value('folio'))->toBeNull();
        expect(fn()=> $service->guardar([3=>['anterior'=>null,'nuevo'=>'00ab']]))->toThrow(\Illuminate\Validation\ValidationException::class);
        expect(fn()=> $service->guardar([1=>['anterior'=>null,'nuevo'=>'0005']]))->toThrow(\Illuminate\Validation\ValidationException::class);
        expect(fn()=> $service->guardar([3=>['anterior'=>null,'nuevo'=>'12345678901']]))->toThrow(\Illuminate\Validation\ValidationException::class);
        expect(fn()=> $service->guardar([1=>['anterior'=>'00AB','nuevo'=>'0008'],3=>['anterior'=>null,'nuevo'=>'0008']]))->toThrow(\Illuminate\Validation\ValidationException::class);
        expect($service->guardar([1=>['anterior'=>'00AB','nuevo'=>'0001'],2=>['anterior'=>'0001','nuevo'=>'00AB']]))->toBe(2);
        expect(DB::table('inscripciones')->where('id',1)->value('folio'))->toBe('0001');
        expect($service->guardar([1=>['anterior'=>'0001','nuevo'=>null]]))->toBe(1);
        expect(DB::table('inscripciones')->where('id',1)->value('folio'))->toBeNull();
    } finally { DB::purge('sqlite'); }
});

it('protege las tres exportaciones y conserva sus formatos', function () {
    $ruta = Route::getRoutes()->getByName('admin.control-folios.exportar');
    expect($ruta)->not->toBeNull()->and($ruta->gatherMiddleware())->toContain('auth', 'can:admin.administracion');
    expect($ruta->wheres['formato'])->toBe('pdf|word|excel');
});
