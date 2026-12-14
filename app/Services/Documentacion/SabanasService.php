<?php

namespace App\Services\Documentacion;

use App\Models\Inscripcion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SabanasService
{
    public const MAX_ALUMNOS = 5000;

    /** Conserva las condiciones históricas de expedición, incluso para selección individual. */
    public function elegibles(array $filtros = [], string $busqueda = ''): Builder
    {
        $base = Inscripcion::query()
            ->where('inscripciones.status', 'true')
            ->whereRaw("TRIM(inscripciones.matricula) REGEXP '^[0-9]+$'")
            ->whereHas('licenciatura', fn ($q) => $q->whereNotNull('RVOE')->where('RVOE', '!=', ''));

        foreach (['licenciatura_ids' => 'licenciatura_id', 'generacion_ids' => 'generacion_id'] as $key => $column) {
            if (! empty($filtros[$key])) {
                $base->whereIntegerInRaw('inscripciones.'.$column, $filtros[$key]);
            }
        }
        if (array_key_exists('alumno_ids', $filtros)) {
            $base->whereIntegerInRaw('inscripciones.id', $filtros['alumno_ids']);
        }
        foreach (preg_split('/\s+/u', trim(mb_substr($busqueda, 0, 120)), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            $base->where(function ($q) use ($token) {
                foreach (['nombre', 'apellido_paterno', 'apellido_materno', 'matricula', 'matricula_interna', 'folio'] as $column) {
                    $q->orWhere('inscripciones.'.$column, 'like', '%'.$token.'%');
                }
            });
        }

        return $base;
    }

    /** Una sola consulta para vista previa y Excel: no mezcla notas de otros planes o generaciones. */
    public function consulta(array $filtros = [], string $busqueda = ''): Builder
    {
        $base = $this->elegibles($filtros, $busqueda);
        $numerica = "c.calificacion REGEXP '^[0-9]+([.][0-9]+)?$'";
        $credito = "m.creditos REGEXP '^[0-9]+([.][0-9]+)?$'";
        $stats = DB::table('calificaciones as c')
            ->leftJoin('asignacion_materias as am', 'am.id', '=', 'c.asignacion_materia_id')
            ->leftJoin('materias as m', 'm.id', '=', 'am.materia_id')
            ->select('c.alumno_id', 'c.licenciatura_id', 'c.generacion_id')
            ->selectRaw("TRUNCATE(AVG(CASE WHEN {$numerica} THEN c.calificacion + 0 ELSE NULL END), 1) AS promedio_final")
            ->selectRaw("COUNT(DISTINCT CASE WHEN {$numerica} THEN c.asignacion_materia_id ELSE NULL END) AS total_materias")
            ->selectRaw("SUM(CASE WHEN {$numerica} AND {$credito} THEN m.creditos + 0 ELSE 0 END) AS total_creditos")
            ->whereIn('c.alumno_id', (clone $base)->select('inscripciones.id'))
            ->groupBy('c.alumno_id', 'c.licenciatura_id', 'c.generacion_id');
        $plan = DB::table('materias as m')->select('m.licenciatura_id')
            ->selectRaw("SUM(CASE WHEN {$credito} THEN m.creditos + 0 ELSE 0 END) AS total_creditos_licenciatura")
            ->groupBy('m.licenciatura_id');

        return $base->leftJoinSub($stats, 'stats', function ($join) {
            $join->on('stats.alumno_id', '=', 'inscripciones.id')
                ->on('stats.licenciatura_id', '=', 'inscripciones.licenciatura_id')
                ->on('stats.generacion_id', '=', 'inscripciones.generacion_id');
        })->leftJoinSub($plan, 'plan', fn ($join) => $join->on('plan.licenciatura_id', '=', 'inscripciones.licenciatura_id'))
            ->select('inscripciones.*')->addSelect(['stats.promedio_final', 'stats.total_materias', 'stats.total_creditos', 'plan.total_creditos_licenciatura'])
            ->with(['licenciatura:id,nombre,RVOE', 'generacion:id,generacion'])
            ->orderBy('inscripciones.folio')->orderBy('inscripciones.id');
    }

    public function validarFiltros(array $datos): array
    {
        $v = Validator::make($datos, [
            'modo' => 'required|in:filtros,alumnos,todos',
            'licenciatura_ids' => 'sometimes|array|list|max:500',
            'licenciatura_ids.*' => 'required|integer|min:1|distinct',
            'generacion_ids' => 'sometimes|array|list|max:500',
            'generacion_ids.*' => 'required|integer|min:1|distinct',
            'alumno_ids' => 'sometimes|array|list|max:'.self::MAX_ALUMNOS,
            'alumno_ids.*' => 'required|integer|min:1|distinct',
        ]);
        if ($v->fails()) {
            $this->rechazar('La selección no es válida. Revisa los filtros.');
        }
        $f = $v->validated();
        $lic = $f['licenciatura_ids'] ?? [];
        $gen = $f['generacion_ids'] ?? [];
        $ids = $f['alumno_ids'] ?? [];
        foreach (['licenciaturas' => $lic, 'generaciones' => $gen] as $tabla => $seleccion) {
            if ($seleccion && DB::table($tabla)->whereIntegerInRaw('id', $seleccion)->count() !== count($seleccion)) {
                $this->rechazar('Una licenciatura o generación ya no existe. Actualiza la selección.');
            }
        }
        if ($f['modo'] === 'filtros' && ($ids || (! $lic && ! $gen))) {
            $this->rechazar('Marca al menos una licenciatura o generación.');
        }
        if ($f['modo'] === 'alumnos' && (! $ids || $lic || $gen)) {
            $this->rechazar('Selecciona al menos un alumno.');
        }
        if ($f['modo'] === 'todos' && ($lic || $gen || $ids)) {
            $this->rechazar('La sábana general no admite filtros adicionales.');
        }
        return $f;
    }

    public function reporte(array $datos): Collection
    {
        $filtros = $this->validarFiltros($datos);
        $rows = $this->consulta($filtros)->get();
        if ($rows->isEmpty()) {
            $this->rechazar('No hay alumnos que cumplan los requisitos de la sábana.');
        }
        if ($filtros['modo'] === 'alumnos' && $rows->count() !== count($filtros['alumno_ids'])) {
            $this->rechazar('Uno o más alumnos seleccionados dejaron de cumplir los requisitos. Actualiza o limpia la selección.');
        }
        return $rows;
    }

    private function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages(['exportacion' => $mensaje]);
    }
}
