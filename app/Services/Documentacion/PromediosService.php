<?php

namespace App\Services\Documentacion;

use App\Models\Escuela;
use App\Models\Inscripcion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PromediosService
{
    public const MAX_ALUMNOS = 5000;

    /** Los enlaces GET anteriores siguen admitiendo una licenciatura y generación. */
    public function filtrosSolicitud(Request $request): array
    {
        if ($request->isMethod('GET')) {
            $legacy = Validator::make($request->query(), [
                'licenciatura_id' => 'required|integer|exists:licenciaturas,id',
                'generacion_id' => 'required|integer|exists:generaciones,id',
            ]);
            abort_if($legacy->fails(), 422, 'Selecciona una licenciatura y una generación válidas.');
            $datos = $legacy->validated();

            return ['modo' => 'filtros', 'licenciatura_ids' => [$datos['licenciatura_id']], 'generacion_ids' => [$datos['generacion_id']]];
        }

        // Un único campo JSON evita el límite PHP max_input_vars en selecciones grandes.
        $raw = $request->input('seleccion');
        abort_unless(is_string($raw) && strlen($raw) <= 150000, 422, 'Selección de promedios no válida.');
        $datos = json_decode($raw, true);
        abort_unless(is_array($datos) && ! array_is_list($datos), 422, 'Selección de promedios no válida.');

        return $this->validarFiltros($datos);
    }

    public function validarFiltros(array $datos): array
    {
        $validator = Validator::make($datos, [
            'modo' => 'required|in:filtros,alumnos,todos',
            'licenciatura_ids' => 'sometimes|array|list|max:500',
            'licenciatura_ids.*' => 'required|integer|min:1|distinct',
            'generacion_ids' => 'sometimes|array|list|max:500',
            'generacion_ids.*' => 'required|integer|min:1|distinct',
            'alumno_ids' => 'sometimes|array|list|max:'.self::MAX_ALUMNOS,
            'alumno_ids.*' => 'required|integer|min:1|distinct',
        ]);
        abort_if($validator->fails(), 422, 'Los filtros o alumnos seleccionados no son válidos.');
        $filtros = $validator->validated();
        $lic = $filtros['licenciatura_ids'] ?? [];
        $gen = $filtros['generacion_ids'] ?? [];
        $alumnos = $filtros['alumno_ids'] ?? [];
        foreach (['licenciaturas' => $lic, 'generaciones' => $gen] as $tabla => $ids) {
            abort_if($ids && DB::table($tabla)->whereIntegerInRaw('id', $ids)->count() !== count($ids), 422, 'Una licenciatura o generación seleccionada ya no existe.');
        }

        return match ($filtros['modo']) {
            'filtros' => $this->validarCombinacion($lic, $gen, $alumnos),
            'alumnos' => $this->validarAlumnos($lic, $gen, $alumnos),
            'todos' => $this->validarGeneral($lic, $gen, $alumnos),
        };
    }

    private function validarCombinacion(array $lic, array $gen, array $alumnos): array
    {
        abort_if((! $lic && ! $gen) || $alumnos, 422, 'Selecciona al menos una licenciatura o generación.');

        return ['modo' => 'filtros', 'licenciatura_ids' => $lic, 'generacion_ids' => $gen];
    }

    private function validarAlumnos(array $lic, array $gen, array $alumnos): array
    {
        abort_if(! $alumnos || $lic || $gen, 422, 'Selecciona al menos un alumno para el reporte.');
        $activos = Inscripcion::query()->where('status', 'true')->whereIntegerInRaw('id', $alumnos)->count();
        abort_unless($activos === count($alumnos), 422, 'Uno o más alumnos ya no están disponibles. Actualiza la selección.');

        return ['modo' => 'alumnos', 'alumno_ids' => $alumnos];
    }

    private function validarGeneral(array $lic, array $gen, array $alumnos): array
    {
        abort_if($lic || $gen || $alumnos, 422, 'El reporte general no admite selecciones adicionales.');

        return ['modo' => 'todos'];
    }

    /** Consulta compartida por la vista previa y las dos exportaciones. */
    public function consulta(array $filtros, string $busqueda = ''): Builder
    {
        $base = Inscripcion::query()->where('inscripciones.status', 'true');
        foreach (['licenciatura_ids' => 'licenciatura_id', 'generacion_ids' => 'generacion_id'] as $key => $column) {
            if (! empty($filtros[$key])) {
                $base->whereIntegerInRaw('inscripciones.'.$column, $filtros[$key]);
            }
        }
        if (array_key_exists('alumno_ids', $filtros)) {
            $base->whereIntegerInRaw('inscripciones.id', $filtros['alumno_ids']);
        }
        foreach (preg_split('/\s+/u', trim(mb_substr($busqueda, 0, 120)), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            $base->where(function ($query) use ($token) {
                foreach (['nombre', 'apellido_paterno', 'apellido_materno', 'matricula', 'matricula_interna'] as $column) {
                    $query->orWhere('inscripciones.'.$column, 'like', '%'.$token.'%');
                }
            });
        }

        // Mismo criterio histórico: promedio de registros numéricos, truncado a un decimal;
        // materias distintas. [.] representa el punto literal sin escapes de MySQL.
        $numerica = "c.calificacion REGEXP '^[0-9]+([.][0-9]+)?$'";
        $stats = DB::table('calificaciones as c')
            ->select('c.alumno_id', 'c.licenciatura_id', 'c.generacion_id')
            ->selectRaw("TRUNCATE(AVG(CASE WHEN {$numerica} THEN c.calificacion + 0 ELSE NULL END), 1) AS promedio_final")
            ->selectRaw("COUNT(DISTINCT CASE WHEN {$numerica} THEN c.asignacion_materia_id ELSE NULL END) AS total_materias")
            ->whereIn('c.alumno_id', (clone $base)->select('inscripciones.id'))
            ->groupBy('c.alumno_id', 'c.licenciatura_id', 'c.generacion_id');

        return $base->leftJoinSub($stats, 'stats', function ($join) {
            $join->on('stats.alumno_id', '=', 'inscripciones.id')
                ->on('stats.licenciatura_id', '=', 'inscripciones.licenciatura_id')
                ->on('stats.generacion_id', '=', 'inscripciones.generacion_id');
        })->select([
            'inscripciones.id', 'inscripciones.licenciatura_id', 'inscripciones.generacion_id',
            'inscripciones.nombre', 'inscripciones.apellido_paterno', 'inscripciones.apellido_materno',
            'inscripciones.matricula', 'inscripciones.matricula_interna',
            'stats.promedio_final', 'stats.total_materias',
        ])->with(['licenciatura:id,nombre,imagen', 'generacion:id,generacion'])
            ->orderBy('inscripciones.apellido_paterno')->orderBy('inscripciones.apellido_materno')
            ->orderBy('inscripciones.nombre')->orderBy('inscripciones.id');
    }

    public function reporte(array $filtros): array
    {
        $alumnos = $this->consulta($filtros)->get();
        abort_if($alumnos->isEmpty(), 422, 'No hay alumnos activos que coincidan con la selección.');
        if ($filtros['modo'] === 'alumnos') {
            abort_unless($alumnos->count() === count($filtros['alumno_ids']), 422, 'La selección cambió. Actualiza los alumnos.');
        }
        $grupos = $alumnos->groupBy(fn ($a) => $a->licenciatura_id.':'.$a->generacion_id)
            ->map(fn ($grupo) => [
                'licenciatura' => $grupo->first()->licenciatura,
                'generacion' => $grupo->first()->generacion,
                'alumnos' => $grupo->values(),
            ])->sort(function ($a, $b) {
                return strnatcasecmp($a['licenciatura']?->nombre ?? '', $b['licenciatura']?->nombre ?? '')
                    ?: strnatcasecmp($b['generacion']?->generacion ?? '', $a['generacion']?->generacion ?? '');
            })->values();
        $alcance = match ($filtros['modo']) {
            'alumnos' => 'Selección personalizada de alumnos',
            'todos' => 'Reporte general institucional',
            default => 'Selección por licenciaturas y generaciones',
        };
        $escuela = Escuela::query()->first();
        $total = $alumnos->count();
        $conPromedio = $alumnos->whereNotNull('promedio_final')->count();
        $filename = 'LISTA_PROMEDIOS_'.match ($filtros['modo']) {
            'alumnos' => 'ALUMNOS', 'todos' => 'GENERAL', default => 'SELECCION',
        }.'_'.now()->format('Ymd_His');
        if ($grupos->count() === 1 && $filtros['modo'] === 'filtros') {
            $g = $grupos->first();
            $nombres = app(DocumentacionExportService::class);
            $filename = 'LISTA_PROMEDIOS_'.$nombres->nombreSeguro($g['licenciatura']?->nombre).'_GEN_'.$nombres->nombreSeguro($g['generacion']?->generacion);
        }

        return compact('grupos', 'alcance', 'escuela', 'total', 'conPromedio', 'filename');
    }
}
