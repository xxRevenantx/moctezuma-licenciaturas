<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListaProfesorZipService
{
    /** Directorio privado por petición; el ZIP se conserva solo hasta su envío. */
    public function descargar(array $reporte, array $datos, callable $generar): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        $uuid = (string) Str::uuid();
        $base = 'exportaciones/listas-institucionales';
        $temporal = $base.'/'.$uuid;
        if (!$disk->makeDirectory($temporal)) {
            throw new RuntimeException('No se pudo crear el directorio temporal.');
        }
        $rutaZip = $disk->path($base.'/'.$uuid.'.zip');
        $zip = new ZipArchive();
        $abierto = false;
        $entregar = false;
        $total = 0;
        $contexto = $reporte['contexto'];
        $multiplicador = $datos['tipo'] === 'ambas' ? 2 : 1;
        $esperados = $reporte['resumen']['materias_grupos'] * $multiplicador;
        $lineas = ['CENTRO UNIVERSITARIO MOCTEZUMA — EXPORTACIÓN DE LISTAS',
            'Ciclo: '.$contexto['ciclo_escolar'].' | Periodo: '.$contexto['periodo_escolar'],
            'Tipo: '.$datos['tipo'].' | Alumnos: '.$datos['filtro_alumnos'],
            'Filtros: '.implode(' | ', $reporte['filtros_texto']), ''];
        $carpetas = [];
        try {
            if ($zip->open($rutaZip, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('No fue posible crear el archivo ZIP.');
            }
            $abierto = true;
            foreach ($reporte['profesores'] as $docente) {
                $carpeta = $this->carpetaDocente($docente['nombre'], $docente['id'], $carpetas);
                $dir = $temporal.'/profesor-'.$docente['id'];
                if (!$disk->makeDirectory($dir) || !$zip->addEmptyDir($carpeta)) {
                    throw new RuntimeException('No se pudo crear la carpeta del docente.');
                }
                [$documentos, $omitidas] = $generar($docente, $dir);
                $previstos = $docente['total_listas'] * $multiplicador;
                $lineas[] = $docente['nombre'].' — '.count($documentos).'/'.$previstos.' PDF(s)';
                foreach ($documentos as $documento) {
                    $archivo = $this->nombrePdf($documento);
                    $entrada = $carpeta.'/'.$archivo;
                    if ($zip->locateName($entrada) !== false || !is_file($documento['ruta']) || !$zip->addFile($documento['ruta'], $entrada)) {
                        throw new RuntimeException('No se pudo agregar una lista al ZIP sin sobrescribir archivos.');
                    }
                    $lineas[] = '  OK: '.$archivo.' | Materia: '.$documento['materia'].' | Alumnos: '.$documento['alumnos'];
                    $total++;
                }
                foreach ($omitidas as $omision) {
                    $lineas[] = '  OMITIDA: '.$omision['tipo'].' | '.$omision['materia'].' | '.$omision['licenciatura'].' | '.$omision['modalidad'].' | Cuat. '.$omision['cuatrimestre'].' | Gen. '.$omision['generacion'].' | '.$omision['motivo'];
                }
                $lineas[] = '';
            }
            array_splice($lineas, 3, 0, [
                'Profesores: '.$reporte['resumen']['profesores'],
                'PDF esperados: '.$esperados.' | Generados: '.$total.' | No generados: '.($esperados-$total),
                $total === $esperados ? 'ESTADO: COMPLETO' : 'ESTADO: INCOMPLETO. Revisa las incidencias de cada profesor.',
            ]);
            if (!$zip->addFromString('00_REPORTE_DE_EXPORTACION.txt', "\xEF\xBB\xBF".implode("\r\n", $lineas)."\r\n")) {
                throw new RuntimeException('No se pudo incluir el reporte de exportación.');
            }
            $cerrado = $zip->close();
            $abierto = false;
            if (!$cerrado) {
                throw new RuntimeException('No se pudo finalizar el ZIP.');
            }
            clearstatcache(true, $rutaZip);
            $nombre = 'LISTAS_PROFESORES_'.$this->segmento($contexto['ciclo_escolar'], 20).'_'.$this->segmento($contexto['periodo_escolar'], 20).'_'.now()->format('Ymd_His').'.zip';
            $respuesta = response()->download($rutaZip, $nombre, [
                'Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store',
                'X-Listas-Generadas' => (string) $total, 'X-Listas-Esperadas' => (string) $esperados,
            ])->deleteFileAfterSend(true);
            $entregar = true;
            return $respuesta;
        } finally {
            if ($abierto) {
                $zip->close();
            }
            // ZipArchive lee los archivos fuente al cerrar, no al llamar addFile.
            $disk->deleteDirectory($temporal);
            if (!$entregar && is_file($rutaZip)) {
                @unlink($rutaZip);
            }
        }
    }

    public function carpetaDocente(string $nombre, int $id, array &$usadas): string
    {
        $base = $this->segmento($nombre, 70);
        $nombre = $base;
        if (isset($usadas[strtolower($nombre)])) {
            $nombre = $base.' - ID '.$id;
            $numero = 2;
            while (isset($usadas[strtolower($nombre)])) {
                $nombre = $base.' - ID '.$id.' - '.$numero++;
            }
        }
        $usadas[strtolower($nombre)] = true;
        return $nombre;
    }

    public function nombrePdf(array $doc): string
    {
        return implode(' - ', [
            $this->segmento($doc['tipo'], 15),
            $this->segmento($doc['licenciatura'], 24),
            'Cuat '.$this->segmento((string) $doc['cuatrimestre'], 8),
            'Gen '.$this->segmento($doc['generacion'], 15),
            $this->segmento($doc['modalidad'], 18),
            $this->segmento($doc['materia'], 48),
            'ID '.(int) $doc['asignacion_id'].'-G'.(int) $doc['generacion_id'],
        ]).'.pdf';
    }

    private function segmento(string $texto, int $max): string
    {
        $limpio = trim(substr(preg_replace('/[^A-Za-z0-9 _-]+/', '-', Str::ascii($texto)) ?? '', 0, $max), ' .-_');
        if ($limpio === '' || preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])$/i', $limpio)) {
            $limpio = 'REGISTRO-'.$limpio;
        }
        return $limpio;
    }
}
