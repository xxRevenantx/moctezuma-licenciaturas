<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CapturaFoliosService
{
    /** No convierte a número: conserva ceros iniciales. */
    public static function normalizar(string $folio): ?string
    {
        $valor = mb_strtoupper(trim($folio), 'UTF-8');
        return $valor === '' ? null : $valor;
    }

    /** @param array<int, array{anterior:?string, nuevo:?string}> $cambios */
    public function guardar(array $cambios): int
    {
        if (count($cambios) > 100) {
            throw ValidationException::withMessages(['captura' => 'Máximo 100 alumnos por lote.']);
        }
        if (!$cambios) return 0;
        return DB::transaction(function () use ($cambios) {
            // Orden fijo de bloqueo: serializa capturas de este módulo y evita escrituras parciales.
            $registros = DB::table('inscripciones')->orderBy('id')->lockForUpdate()->get(['id', 'folio'])->keyBy('id');
            $modificados = [];
            foreach ($cambios as $id => $cambio) {
                $actual = $registros->get($id);
                if (!$actual || $actual->folio !== $cambio['anterior']) {
                    throw ValidationException::withMessages(['captura' => "El alumno #{$id} cambió desde que abriste la captura. Cancela y vuelve a abrirla."]);
                }
                $nuevo = $cambio['nuevo'] === null ? null : self::normalizar($cambio['nuevo']);
                if ($nuevo !== null && (mb_strlen($nuevo) > 10 || preg_match('/[\x00-\x1F\x7F]/u', $nuevo))) {
                    throw ValidationException::withMessages(['captura' => "Folio inválido para el alumno #{$id}: máximo 10 caracteres, sin caracteres de control."]);
                }
                if ($actual->folio === $nuevo) continue;
                DB::table('inscripciones')->where('id', $id)->update(['folio' => $nuevo, 'updated_at' => now()]);
                $modificados[$id] = $nuevo;
            }
            // Valida el estado final, incluso si dos folios se intercambian en el mismo lote.
            foreach ($modificados as $id => $nuevo) {
                if ($nuevo !== null && DB::table('inscripciones')->where('id', '<>', $id)
                    ->whereRaw('UPPER(TRIM(folio)) = ?', [$nuevo])->exists()) {
                    throw ValidationException::withMessages(['captura' => "El folio {$nuevo} del alumno #{$id} está duplicado. No se guardó ningún cambio del lote."]);
                }
            }
            return count($modificados);
        }, 3);
    }
}
