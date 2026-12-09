<?php

namespace App\Support\Pdf;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FrameDecorator\Table;

/** Completa los separadores sin modificar el flujo ni los datos del certificado. */
final class CertificadoBordes
{
    public static function registrar(Dompdf $dompdf): void
    {
        // setCallbacks reemplaza la lista: conservar otros callbacks registrados.
        $callbacks = [];
        foreach ($dompdf->getCallbacks() as $evento => $funciones) {
            foreach ($funciones as $funcion) {
                $callbacks[] = ['event' => $evento, 'f' => $funcion];
            }
        }

        $callbacks[] = ['event' => 'end_frame', 'f' => self::completar(...)];
        $dompdf->setCallbacks($callbacks);
    }

    private static function completar($frame, Canvas $canvas): void
    {
        if (!$frame instanceof Table) {
            return;
        }

        $clases = preg_split('/\s+/', trim($frame->get_node()->getAttribute('class')));
        $izquierda = in_array('tbl1', $clases, true);
        $derecha = in_array('tbl2', $clases, true);
        if (!$izquierda && !$derecha) {
            return;
        }

        $principal = Table::find_parent_table($frame);
        if (!$principal instanceof Table || !in_array('tblPrincipal', preg_split('/\s+/', trim($principal->get_node()->getAttribute('class'))), true)) {
            return;
        }

        $mapa = $frame->get_cellmap();
        $mapaPrincipal = $principal->get_cellmap();
        if ($mapa->get_num_rows() < 1 || $mapa->get_num_cols() !== 3 || $mapaPrincipal->get_num_rows() < 1) {
            return;
        }

        // Usar las mismas coordenadas en puntos que el renderizador de bordes
        // colapsados de DomPDF. No estimar alturas contando asignaturas.
        [$x, $y] = $frame->get_position();
        [, $yPrincipal] = $principal->get_position();
        $ultimaFila = $mapa->get_num_rows() - 1;
        $fila = $mapa->get_row($ultimaFila);
        $filaPrincipal = $mapaPrincipal->get_row($mapaPrincipal->get_num_rows() - 1);
        $inicio = $y + $fila['y'] + $fila['height'];
        $fin = $yPrincipal + $filaPrincipal['y'] + $filaPrincipal['height'];

        if (!is_finite($inicio) || !is_finite($fin) || $fin <= $inicio) {
            return;
        }

        // La tabla derecha también aporta el separador central del certificado.
        foreach ($derecha ? [0, 1, 2] : [1, 2] as $indice) {
            $columna = $mapa->get_column($indice);
            $borde = $mapa->get_border_properties($ultimaFila, $indice)['left'];
            $ancho = (float) $borde['width'];
            if ($ancho <= 0) {
                continue;
            }

            $posicionX = $x + $columna['x'];
            $canvas->line($posicionX, $inicio, $posicionX, $fin, [0, 0, 0], $ancho);
        }
    }
}
