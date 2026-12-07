<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Control documental y captura de folios. El folio pertenece a la inscripción. */
class ControlFoliosService
{
    public const ESTADOS = ['todos', 'faltantes', 'vencido', 'pendiente', 'revision', 'registrado', 'duplicado'];

    private static function fechaValida(?string $fecha): bool
    {
        return $fecha !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha)
            && checkdate((int) substr($fecha, 5, 2), (int) substr($fecha, 8, 2), (int) substr($fecha, 0, 4));
    }

    /** La fecha del noveno cuatrimestre tiene prioridad sobre el nombre de la generación. */
    public static function estadoGeneracion(?string $generacion, ?string $termino, string $hoy): string
    {
        if (self::fechaValida($termino)) {
            return $termino < $hoy ? 'vencido' : 'pendiente';
        }

        // No inventar un día de egreso: el año actual sin calendario requiere revisión.
        if (preg_match('/^\s*(\d{4})\s*[-–—]\s*(\d{4})(?:\s+.*)?$/uD', $generacion ?? '', $partes)
            && (int) $partes[2] > (int) $partes[1]) {
            $anio = (int) substr($hoy, 0, 4);
            return (int) $partes[2] < $anio ? 'vencido' : ((int) $partes[2] > $anio ? 'pendiente' : 'revision');
        }

        return 'revision';
    }

    /** Una consulta por generación; no se depende de los IDs de cuatrimestre. */
    public function calendario(): array
    {
        $finales = DB::table('periodos as p')
            ->join('cuatrimestres as c', 'c.id', '=', 'p.cuatrimestre_id')
            ->where('c.cuatrimestre', '9')
            ->whereNotNull('p.termino_periodo')
            ->groupBy('p.generacion_id')
            ->selectRaw('p.generacion_id, MAX(p.termino_periodo) as termino');

        $hoy = now()->toDateString();

        return DB::table('generaciones as g')
            ->leftJoinSub($finales, 'fin', 'fin.generacion_id', '=', 'g.id')
            ->get(['g.id', 'g.generacion', 'fin.termino'])
            ->mapWithKeys(fn ($g) => [$g->id => [
                'estado' => self::estadoGeneracion($g->generacion, $g->termino, $hoy),
                'termino' => self::fechaValida($g->termino) ? $g->termino : null,
            ]])->all();
    }

    public function consulta(array $calendario, array $filtros = []): Builder
    {
        $vencidas = array_keys(array_filter($calendario, fn ($g) => $g['estado'] === 'vencido'));
        $pendientes = array_keys(array_filter($calendario, fn ($g) => $g['estado'] === 'pendiente'));
        // IN (NULL) no coincide con ningún ID; los demás valores siempre son enteros de BD.
        $in = fn (array $ids) => $ids ? implode(',', array_fill(0, count($ids), '?')) : 'NULL';
        $estado = "CASE WHEN d.cantidad > 1 THEN 'duplicado' WHEN TRIM(COALESCE(i.folio, '')) <> '' THEN 'registrado'
            WHEN i.egresado = 'true' OR i.generacion_id IN ({$in($vencidas)}) THEN 'vencido'
            WHEN i.generacion_id IN ({$in($pendientes)}) THEN 'pendiente'
            ELSE 'revision' END";

        // Comparación institucional, también contra bajas y registros fuera del filtro.
        $duplicados = $this->duplicados();
        $base = DB::table('inscripciones as i')
            ->leftJoinSub($duplicados, 'd', fn ($join) => $join->on(DB::raw('UPPER(TRIM(i.folio))'), '=', 'd.clave'))
            ->leftJoin('generaciones as g', 'g.id', '=', 'i.generacion_id')
            ->leftJoin('licenciaturas as l', 'l.id', '=', 'i.licenciatura_id')
            ->leftJoin('modalidades as m', 'm.id', '=', 'i.modalidad_id')
            ->select(['i.id', 'i.nombre', 'i.apellido_paterno', 'i.apellido_materno', 'i.matricula', 'i.matricula_interna', 'i.folio', 'i.status', 'i.fecha_baja', 'i.egresado', 'i.generacion_id', 'g.generacion', 'l.nombre as licenciatura', 'm.nombre as modalidad'])
            ->selectRaw("CASE WHEN i.fecha_baja IS NOT NULL OR (i.status = 'false' AND i.egresado <> 'true') THEN 'baja' WHEN i.egresado = 'true' THEN 'egresado' ELSE 'activo' END as situacion")
            ->selectRaw('COALESCE(d.cantidad, 0) as coincidencias_folio')
            ->selectRaw($estado.' as estado_folio', [...$vencidas, ...$pendientes]);

        $bajas = $filtros['bajas'] ?? 'excluir';
        if ($bajas === 'solo') {
            $base->where(fn (Builder $q) => $q->whereNotNull('i.fecha_baja')->orWhere(fn (Builder $q) => $q->where('i.status', 'false')->where('i.egresado', '<>', 'true')));
        } elseif ($bajas !== 'incluir') {
            $base->whereNull('i.fecha_baja')->where(fn (Builder $q) => $q->where('i.status', 'true')->orWhere('i.egresado', 'true'));
        }

        foreach (['licenciatura_id', 'modalidad_id', 'generacion_id'] as $campo) {
            $valor = $filtros[$campo] ?? '';
            if (is_scalar($valor) && ctype_digit((string) $valor) && (int) $valor > 0) {
                $base->where('i.'.$campo, (int) $valor);
            }
        }
        $busqueda = trim((string) ($filtros['search'] ?? ''));
        if ($busqueda !== '') {
            // Cada palabra debe aparecer en alguno de los campos; permite buscar por nombre completo.
            foreach (array_slice(preg_split('/\s+/u', $busqueda, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 8) as $palabra) {
                $base->where(function (Builder $q) use ($palabra) {
                    foreach (['nombre', 'apellido_paterno', 'apellido_materno', 'matricula', 'matricula_interna', 'folio'] as $campo) {
                        $q->orWhere('i.'.$campo, 'like', '%'.$palabra.'%');
                    }
                });
            }
        }

        return DB::query()->fromSub($base, 'folios');
    }

    public function filtrarEstado(Builder $consulta, string $estado): Builder
    {
        if ($estado === 'faltantes') {
            return $consulta->whereIn('estado_folio', ['vencido', 'pendiente', 'revision']);
        }
        if (in_array($estado, ['vencido', 'pendiente', 'revision', 'registrado', 'duplicado'], true)) {
            return $consulta->where('estado_folio', $estado);
        }

        return $consulta;
    }

    public function resumen(Builder $consulta): array
    {
        $conteos = (clone $consulta)->select('estado_folio')->selectRaw('COUNT(*) as cantidad')
            ->groupBy('estado_folio')->pluck('cantidad', 'estado_folio');
        $resumen = [];
        foreach (['vencido', 'pendiente', 'revision', 'registrado', 'duplicado'] as $estado) {
            $resumen[$estado] = (int) ($conteos[$estado] ?? 0);
        }
        $resumen['faltantes'] = $resumen['vencido'] + $resumen['pendiente'] + $resumen['revision'];
        $resumen['todos'] = $resumen['faltantes'] + $resumen['registrado'] + $resumen['duplicado'];

        return $resumen;
    }

    public function duplicados(): Builder
    {
        return DB::table('inscripciones')->whereNotNull('folio')->whereRaw("TRIM(folio) <> ''")
            ->selectRaw('UPPER(TRIM(folio)) as clave, COUNT(*) as cantidad')
            ->groupByRaw('UPPER(TRIM(folio))')->havingRaw('COUNT(*) > 1');
    }

    public function ordenar(Builder $consulta): Builder
    {
        return $consulta->orderByRaw("CASE estado_folio WHEN 'vencido' THEN 0 WHEN 'duplicado' THEN 1 WHEN 'revision' THEN 2 WHEN 'pendiente' THEN 3 ELSE 4 END")
            ->orderBy('licenciatura')->orderBy('generacion')->orderBy('apellido_paterno')->orderBy('apellido_materno')->orderBy('nombre')->orderBy('id');
    }

    public static function etiqueta(string $estado): string
    {
        return match ($estado) {
            'vencido' => 'Con alerta', 'duplicado' => 'Duplicado', 'pendiente' => 'Pendiente',
            'revision' => 'Por verificar', 'registrado' => 'Registrado', default => 'Sin clasificar',
        };
    }

    public function resumenGlobal(): array
    {
        return $this->resumen($this->consulta($this->calendario()));
    }
}
