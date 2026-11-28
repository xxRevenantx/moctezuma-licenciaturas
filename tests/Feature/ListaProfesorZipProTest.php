<?php

use App\Services\ListaProfesorZipService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

it('registra la exportación institucional con autenticación, permiso y POST', function () {
    $ruta = Route::getRoutes()->getByName('admin.profesor.listas.zip');
    expect($ruta)->not->toBeNull();
    expect($ruta->methods())->toContain('POST');
    expect($ruta->gatherMiddleware())->toContain('auth', 'can:admin.administracion');
});

it('genera nombres seguros y distingue docentes homónimos y generaciones', function () {
    $service = app(ListaProfesorZipService::class);
    $usadas = [];
    $a = $service->carpetaDocente('GARCÍA / LÓPEZ', 1, $usadas);
    $b = $service->carpetaDocente('GARCIA / LOPEZ', 2, $usadas);
    expect($a)->not->toBe($b);
    expect($a)->not->toContain('/');
    expect($service->carpetaDocente('CON', 3, $usadas))->not->toBe('CON');
    $doc = ['tipo' => 'Evaluación', 'licenciatura' => 'Nutrición', 'cuatrimestre' => 4,
        'generacion' => '2025-2028', 'modalidad' => 'Semiescolarizada', 'materia' => 'Práctica / clínica',
        'asignacion_id' => 30, 'generacion_id' => 6];
    $nombre = $service->nombrePdf($doc);
    expect($nombre)->not->toContain('/');
    expect($nombre)->toEndWith('.pdf');
    expect($service->nombrePdf(array_replace($doc, ['generacion_id' => 7])))->not->toBe($nombre);
});

it('empaqueta PDFs individuales y reporta omisiones sin conservar temporales', function () {
    if (!class_exists(ZipArchive::class)) $this->markTestSkipped('Requiere ext-zip.');
    Storage::fake('local');
    $reporte = [
        'contexto' => ['ciclo_escolar' => '2026-2027', 'periodo_escolar' => 'SEP/DIC'],
        'resumen' => ['materias_grupos' => 2, 'profesores' => 2],
        'filtros_texto' => ['Todas', 'Todas', 'Todas'],
        'profesores' => collect([
            ['id' => 1, 'nombre' => 'DOCENTE UNO', 'total_listas' => 1],
            ['id' => 2, 'nombre' => 'DOCENTE DOS', 'total_listas' => 1],
        ]),
    ];
    $respuesta = app(ListaProfesorZipService::class)->descargar($reporte, ['tipo' => 'ambas', 'filtro_alumnos' => 'todos'], function ($docente, $dir) {
        if ($docente['id'] === 2) return [[], [['tipo' => 'Asistencia y evaluación', 'materia' => 'Prueba', 'licenciatura' => 'Nutrición', 'modalidad' => 'Semiescolarizada', 'cuatrimestre' => 4, 'generacion' => '2025-2028', 'motivo' => 'Sin alumnos']]];
        $docs = [];
        foreach (['Asistencia', 'Evaluación'] as $tipo) {
            $ruta = $dir.'/'.$tipo.'.pdf';
            // El renderer se sustituye solo para comprobar la estructura del ZIP.
            Storage::disk('local')->put($ruta, '%PDF-1.4 prueba');
            $docs[] = ['tipo' => $tipo, 'licenciatura' => 'Nutrición', 'cuatrimestre' => 4, 'generacion' => '2025-2028', 'modalidad' => 'Semiescolarizada', 'materia' => 'Prueba', 'asignacion_id' => 30, 'generacion_id' => 6, 'alumnos' => 10, 'ruta' => Storage::disk('local')->path($ruta)];
        }
        return [$docs, []];
    });
    $archivo = $respuesta->getFile()->getPathname();
    $zip = new ZipArchive();
    try {
        expect($respuesta->headers->get('X-Listas-Generadas'))->toBe('2');
        expect($respuesta->headers->get('X-Listas-Esperadas'))->toBe('4');
        expect($zip->open($archivo))->toBeTrue();
        $entradas = array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        expect($entradas)->toContain('DOCENTE UNO/', 'DOCENTE DOS/', '00_REPORTE_DE_EXPORTACION.txt');
        $pdfs = array_values(array_filter($entradas, fn ($e) => str_ends_with($e, '.pdf')));
        expect($pdfs)->toHaveCount(2);
        foreach ($pdfs as $pdf) {
            expect($pdf)->toStartWith('DOCENTE UNO/');
            expect($zip->getFromName($pdf))->toStartWith('%PDF-');
        }
        expect($zip->getFromName('00_REPORTE_DE_EXPORTACION.txt'))->toContain('ESTADO: INCOMPLETO', 'Sin alumnos');
        expect(Storage::disk('local')->allDirectories('exportaciones/listas-institucionales'))->toBe([]);
    } finally {
        if ($zip->status === ZipArchive::ER_OK) $zip->close();
        if (is_file($archivo)) unlink($archivo);
    }
});
