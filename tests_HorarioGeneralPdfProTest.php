<?php

use App\Services\HorarioGeneralPdfService;
use App\Services\HorarioGeneralService;

function datosHorarioGeneralPdfPro(string $modo, bool $vacio = false): array
{
    $columnas = collect();
    $celdas = collect();
    $horas = collect(['8:00am-9:00am', '9:00am-10:00am', '10:30am-11:30am', '11:30am-12:30pm', '12:30pm-1:30pm', '1:30pm-2:30pm', '2:30pm-3:30pm']);
    $docente = (object) ['nombre' => 'José', 'apellido_paterno' => 'Pérez', 'apellido_materno' => 'García', 'color' => '#006492'];
    foreach ($vacio ? [] : [1 => 3, 4 => 7, 7 => 5] as $cuatrimestre => $cantidad) {
        for ($i = 1; $i <= $cantidad; $i++) {
            $clave = "$cuatrimestre:$i:1";
            $columnas->push(['clave' => $clave, 'cuatrimestre_id' => $cuatrimestre, 'cuatrimestre' => $cuatrimestre, 'licenciatura_corta' => 'Ciencias de la Educación '.$i, 'generacion' => '2026-2029']);
            foreach ($horas as $hora) {
                $celdas->put($hora.'|'.$clave, (object) ['asignacionMateria' => (object) ['materia' => (object) ['nombre' => 'Estructuras organizacionales y gestión del conocimiento'], 'profesor' => $docente]]);
            }
        }
    }
    return [
        'columnasUnicas' => $columnas, 'celdas' => $celdas, 'horasUnicas' => $horas,
        'modo' => $modo, 'cicloEscolar' => '2026-2027', 'periodoEscolar' => 'SEP/DIC',
        'escuela' => (object) ['CCT' => '12PSU0173I'], 'fechaGeneracion' => new DateTimeImmutable('2026-11-27 09:00:00'),
        'totalGeneralHoras' => '105:00',
        'resumenDocentes' => collect([['nombre' => 'Pérez García José', 'color' => '#006492', 'total_horas' => '105:00', 'materias' => collect([['nombre' => 'Estructuras organizacionales y gestión del conocimiento', 'clave' => 'EDU01', 'licenciatura' => 'Educación']])]]),
    ];
}

it('divide los 15 grupos sin omitir ni duplicar columnas', function () {
    $servicio = new HorarioGeneralPdfService;
    $data = datosHorarioGeneralPdfPro('legible');
    $legible = $servicio->bloques($data['columnasUnicas'], 'legible');
    $compacto = $servicio->bloques($data['columnasUnicas'], 'compacto');
    expect($legible->map(fn ($b) => $b->count())->all())->toBe([3, 5, 2, 5])
        ->and($compacto->map(fn ($b) => $b->count())->all())->toBe([8, 7])
        ->and($legible->collapse()->pluck('clave')->all())->toBe($data['columnasUnicas']->pluck('clave')->all());
});

it('genera un PDF de pocas páginas con texto largo y resumen', function (string $modo, int $maximo) {
    $pdf = (new HorarioGeneralPdfService)->generar(datosHorarioGeneralPdfPro($modo));
    preg_match_all('/\/Type\s*\/Page\b/', $pdf, $pages);
    expect(substr($pdf, 0, 5))->toBe('%PDF-')
        ->and(count($pages[0]))->toBeGreaterThan(1)
        ->and(count($pages[0]))->toBeLessThanOrEqual($maximo);
})->with([['legible', 6], ['compacto', 4]]);

it('emite una sola página informativa cuando no hay horarios', function () {
    $pdf = (new HorarioGeneralPdfService)->generar(datosHorarioGeneralPdfPro('legible', true));
    preg_match_all('/\/Type\s*\/Page\b/', $pdf, $pages);
    expect(count($pages[0]))->toBe(1);
});

it('normaliza colores y calcula duración real sin contar el receso visual', function () {
    $servicio = new HorarioGeneralService;
    expect($servicio->colorDocente('#abc'))->toBe('#aabbcc')
        ->and($servicio->colorDocente('invalid'))->toBe('#cbd5e1')
        ->and($servicio->colorSuave('#000'))->toBe('#c2c2c2')
        ->and($servicio->minutosRango('8:00am-9:00am'))->toBe(60)
        ->and($servicio->formatoHoras(5520))->toBe('92:00');
});
