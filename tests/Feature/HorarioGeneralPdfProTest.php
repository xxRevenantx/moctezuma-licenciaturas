<?php

use App\Services\HorarioGeneralPdfService;
use App\Services\HorarioGeneralService;

/** Fixtures passed through the production indexing service, not hand-built PDF keys. */
function datosHorarioGeneralPdfPro(string $modo, bool $vacio = false): array
{
    $servicio = new HorarioGeneralService;
    $horarios = collect();
    $horas = ['8:00am-9:00am', '9:00am-10:00am', '10:30am-11:30am', '11:30am-12:30pm', '12:30pm-1:30pm', '1:30pm-2:30pm', '2:30pm-3:30pm'];
    $docente = (object) ['id' => 1, 'nombre' => 'José', 'apellido_paterno' => 'Pérez', 'apellido_materno' => 'García', 'color' => '#006492'];
    $i = 0;
    foreach ($vacio ? [] : [1 => 3, 4 => 7, 7 => 5] as $cuatrimestre => $cantidad) {
        for ($lic = 1; $lic <= $cantidad; $lic++) {
            foreach ($horas as $hora) {
                $i++;
                $horarios->push((object) [
                    'hora' => $hora, 'cuatrimestre_id' => $cuatrimestre, 'licenciatura_id' => $lic, 'generacion_id' => 1,
                    'cuatrimestre' => (object) ['cuatrimestre' => $cuatrimestre],
                    'licenciatura' => (object) ['nombre' => 'Licenciatura '.$lic, 'nombre_corto' => 'Lic. '.$lic],
                    'generacion' => (object) ['generacion' => '2026-2029'],
                    'asignacionMateria' => (object) ['materia' => (object) ['nombre' => sprintf('MAT%03d', $i)], 'profesor' => $docente],
                ]);
            }
        }
    }
    return [
        'horarios' => $horarios, 'columnasUnicas' => $servicio->columnas($horarios), 'celdas' => $servicio->celdas($horarios), 'horasUnicas' => $servicio->horas($horarios),
        'modo' => $modo, 'cicloEscolar' => '2026-2027', 'periodoEscolar' => 'SEP/DIC',
        'escuela' => (object) ['CCT' => '12PSU0173I'], 'fechaGeneracion' => new DateTimeImmutable('2026-11-27 09:00:00'),
        'totalGeneralHoras' => '105:00',
        'resumenDocentes' => collect([['nombre' => 'Pérez García José', 'color' => '#006492', 'total_horas' => '105:00', 'materias' => collect([['nombre' => 'Materia resumen', 'clave' => 'EDU01', 'licenciatura' => 'Educación']])]]),
    ];
}

/** Extract the actual PDF content streams, including compressed FPDF streams. */
function flujosHorarioGeneralPdfPro(string $pdf): array
{
    preg_match_all('/(?<!end)stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);
    return array_map(static fn ($stream) => @gzuncompress($stream) ?: $stream, $matches[1]);
}

it('usa claves reales de HorarioGeneralService para los 105 registros', function () {
    $data = datosHorarioGeneralPdfPro('compacto');
    $s = new HorarioGeneralService;
    expect($data['celdas']->count())->toBe(105)
        ->and($data['columnasUnicas']->count())->toBe(15);
    foreach ($data['horarios'] as $h) {
        $key = $s->claveCelda($h->hora, $h->cuatrimestre_id, $h->licenciatura_id, $h->generacion_id);
        expect($data['celdas']->get($key))->toBe($h);
    }
});

it('incluye todas las materias en la misma página consolidada', function () {
    $data = datosHorarioGeneralPdfPro('compacto');
    $servicio = new HorarioGeneralPdfService;
    expect($servicio->bloques($data['columnasUnicas'], 'compacto')->map(fn ($b) => $b->count())->all())->toBe([15]);
    $pdf = $servicio->generar($data);
    $streams = flujosHorarioGeneralPdfPro($pdf);
    $matrix = collect($streams)->first(fn ($s) => str_contains($s, 'MAT001'));
    expect($matrix)->not->toBeNull();
    for ($i = 1; $i <= 105; $i++) {
        expect($matrix)->toContain(sprintf('MAT%03d', $i));
    }
    expect($pdf)->toStartWith('%PDF-');
    expect($pdf)->toMatch('/\/MediaBox\s*\[\s*0\s+0\s+1224(?:\.0+)?\s+792(?:\.0+)?\s*\]/');
    expect(implode("\n", $streams))->toContain('Materia resumen');
});

it('conserva todos los grupos y materias en el modo por cuatrimestre', function () {
    $data = datosHorarioGeneralPdfPro('legible');
    $servicio = new HorarioGeneralPdfService;
    expect($servicio->bloques($data['columnasUnicas'], 'legible')->map(fn ($b) => $b->count())->all())->toBe([3, 5, 2, 5]);
    $streams = implode("\n", flujosHorarioGeneralPdfPro($servicio->generar($data)));
    for ($i = 1; $i <= 105; $i++) {
        expect($streams)->toContain(sprintf('MAT%03d', $i));
    }
});

it('emite una sola página informativa si no hay horarios', function () {
    $pdf = (new HorarioGeneralPdfService)->generar(datosHorarioGeneralPdfPro('compacto', true));
    preg_match_all('/\/Type\s*\/Page\b/', $pdf, $pages);
    expect(count($pages[0]))->toBe(1);
});

it('normaliza los colores y calcula la duración real de los bloques', function () {
    $servicio = new HorarioGeneralService;
    expect($servicio->colorDocente('#abc'))->toBe('#aabbcc')
        ->and($servicio->colorDocente('invalid'))->toBe('#cbd5e1')
        ->and($servicio->minutosRango('8:00am-9:00am'))->toBe(60)
        ->and($servicio->formatoHoras(5520))->toBe('92:00');
});
