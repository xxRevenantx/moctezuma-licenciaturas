<?php

namespace App\Services;

use FPDF;
use Illuminate\Support\Collection;

/** PDF vectorial: las alturas se calculan con las métricas reales de la fuente. */
class HorarioGeneralPdfService
{
    private const LEFT = 28;
    private const WIDTH = 1168;
    private const BOTTOM = 748;
    private float $lineHeight = 12;

    private FPDF $pdf;
    private array $data;

    public function bloques(Collection $columnas, string $modo): Collection
    {
        if ($modo === 'compacto') {
            // Como el formato institucional: licenciatura y luego cuatrimestre.
            return $columnas->sortBy(fn ($c) => sprintf('%05d-%03d-%05d', $c['licenciatura_id'], $c['cuatrimestre_id'], $c['generacion_id']))
                ->values()->chunk(16)->values();
        }

        return $columnas->groupBy('cuatrimestre_id')->flatMap(fn ($grupo) => $grupo->chunk(5))->values();
    }

    public function generar(array $data): string
    {
        $this->data = $data;
        $this->lineHeight = 12;
        $this->pdf = new class('L', 'pt', [792, 1224]) extends FPDF {
            public function margenTexto(): void { $this->cMargin = 0; }

            public function Footer(): void
            {
                $this->SetY(-30);
                $this->SetDrawColor(203, 213, 225);
                $this->Line(28, $this->GetY(), 1196, $this->GetY());
                $this->SetFont('Helvetica', '', 8);
                $this->SetTextColor(71, 85, 105);
                $this->SetX(28);
                $this->Cell(1168, 20, 'Centro Universitario Moctezuma  |  Control Escolar  |  '.$this->PageNo().' / {nb}', 0, 0, 'R');
            }
        };
        $this->pdf->margenTexto();
        $this->pdf->SetMargins(self::LEFT, 26, self::LEFT);
        $this->pdf->SetAutoPageBreak(false);
        $this->pdf->AliasNbPages();
        $this->pdf->SetDisplayMode('fullwidth', 'continuous');
        $this->pdf->SetTitle('Horario General Semiescolarizado');
        $this->pdf->SetAuthor('Centro Universitario Moctezuma');
        $this->pdf->SetCreator('Moctezuma Licenciaturas');

        if ($data['columnasUnicas']->isEmpty()) {
            $this->pagina('Sin horarios para los filtros seleccionados');
            return $this->pdf->Output('S');
        }

        foreach ($this->bloques($data['columnasUnicas'], $data['modo']) as $index => $bloque) {
            $this->horario($bloque, $index + 1);
        }
        $this->resumen();

        return $this->pdf->Output('S');
    }

    private function pagina(string $titulo): void
    {
        $p = $this->pdf;
        $p->AddPage();
        foreach ([['letra2.jpg', 28], ['letra.png', 1152]] as [$archivo, $x]) {
            $ruta = public_path('storage/'.$archivo);
            if (is_file($ruta) && is_readable($ruta) && ($imagen = @getimagesize($ruta)) && $imagen[0] > 0 && $imagen[1] > 0) {
                $escala = min(40 / $imagen[0], 40 / $imagen[1]);
                $p->Image($ruta, $x, 26, $imagen[0] * $escala, $imagen[1] * $escala);
            }
        }
        $p->SetTextColor(15, 53, 94);
        $p->SetFont('Helvetica', 'B', 18);
        $p->SetXY(84, 27);
        $p->Cell(1056, 24, 'CENTRO UNIVERSITARIO MOCTEZUMA', 0, 1, 'C');
        $p->SetFont('Helvetica', '', 11);
        $p->SetX(84);
        $p->Cell(1056, 16, $this->texto('HORARIO GENERAL | SEMIESCOLARIZADA | '.$this->data['cicloEscolar'].' · '.$this->data['periodoEscolar'].' | C.C.T. '.($this->data['escuela']?->CCT ?? '—')), 0, 1, 'C');
        $p->SetFont('Helvetica', '', 9);
        $p->SetX(84);
        $p->Cell(1056, 14, $this->texto(($this->data['modo'] === 'compacto' ? 'General consolidado' : 'Detalle por cuatrimestre').'  |  Generado: '.$this->data['fechaGeneracion']->format('d/m/Y H:i')), 0, 1, 'C');
        $p->SetFillColor(0, 100, 146);
        $p->Rect(28, 85, 1168, 3, 'F');
        $p->SetXY(28, 99);
        $p->SetFillColor(237, 247, 251);
        $p->SetFont('Helvetica', 'B', 12);
        $p->Cell(1168, 26, $this->texto('  '.$titulo), 0, 1, 'L', true);
        $p->Ln(9);
    }

    private function horario(Collection $bloque, int $numero): void
    {
        $compacto = $this->data['modo'] === 'compacto';
        $widthHour = $compacto ? 76 : 104;
        $widths = [$widthHour, ...array_fill(0, $bloque->count(), (self::WIDTH - $widthHour) / $bloque->count())];
        $titulo = ($compacto ? 'HORARIO GENERAL CONSOLIDADO' : $bloque->first()['cuatrimestre'].'° CUATRIMESTRE')
            .' | '.$bloque->count().' grupos · Bloque '.$numero;
        $servicio = new HorarioGeneralService;
        $horas = $this->data['horasUnicas'];
        $recesoExplicito = $horas->contains(fn ($h) => $this->esReceso($h));
        // Construir la matriz con la MISMA clave que el servicio y la vista web.
        $crearFilas = function (float $size) use ($bloque, $horas, $recesoExplicito, $servicio, $widthHour, $widths) {
            $headers = [$this->celda('HORA', '', [226,232,240], 9)];
            foreach ($bloque as $col) {
                $headers[] = $this->celda($col['licenciatura_corta'], $col['cuatrimestre'].'° · '.$col['generacion'], [226,232,240], $size);
            }
            $filas = [];
            foreach ($horas as $hora) {
                $cells = [$this->celda($this->horaEtiqueta($hora), '', [248,250,252], 8)];
                $ocupadas = 0;
                foreach ($bloque as $col) {
                    $key = $servicio->claveCelda((string) $hora, (int) $col['cuatrimestre_id'], (int) $col['licenciatura_id'], (int) $col['generacion_id']);
                    $item = $this->data['celdas']->get($key);
                    $prof = $item?->asignacionMateria?->profesor;
                    $materia = $item?->asignacionMateria?->materia;
                    if ($item) {
                        $ocupadas++;
                        $fondo = $this->rgb($prof?->color);
                        $cells[] = $this->celda($materia?->nombre ?? 'Materia no disponible', $prof ? trim($prof->nombre.' '.$prof->apellido_paterno.' '.$prof->apellido_materno) : 'SIN PROFESOR', $fondo, $size, 'C', $this->contraste($fondo));
                    } else {
                        $cells[] = $this->celda('', '', [255,255,255], $size);
                    }
                }
                if ($this->esReceso($hora) && $ocupadas === 0) {
                    $filas[] = [[$cells[0], $this->celda('RECESO', '', [241,245,249], 9)], [$widthHour, self::WIDTH-$widthHour], 19];
                } else {
                    $filas[] = [$cells, $widths, 37];
                }
                $fin = strtotime(trim(explode('-', $hora, 2)[1] ?? ''));
                if (! $recesoExplicito && $fin !== false && date('H:i', $fin) === '10:00') {
                    $filas[] = [[$this->celda('10:00 - 10:30', '', [226,232,240], 8), $this->celda('RECESO', '', [241,245,249], 9)], [$widthHour, self::WIDTH-$widthHour], 19];
                }
            }
            return [$headers, $filas];
        };
        // Ajuste por métricas reales: no truncar títulos ni nombres. Si un horario futuro
        // excede el área incluso al mínimo, fila() continúa en otra hoja con encabezado.
        $size = $compacto ? ($bloque->count() > 10 ? 8.6 : 10) : 10.5;
        $minSize = $compacto ? 6.8 : 8.5;
        $this->pagina($titulo);
        $inicio = $this->pdf->GetY();
        do {
            $this->lineHeight = $size + 1.6;
            [$headers, $filas] = $crearFilas($size);
            $total = $this->alturaFila($headers, $widths, 40);
            foreach ($filas as [$cells, $anchos, $min]) {
                $total += $this->alturaFila($cells, $anchos, $min);
            }
            if ($inicio + $total <= self::BOTTOM || $size <= $minSize) break;
            $size = max($minSize, $size - 0.3);
        } while (true);
        $nueva = function () use ($titulo, $headers, $widths) {
            $this->pagina($titulo.' · Continuación');
            $this->fila($headers, $widths, 40);
        };
        $this->fila($headers, $widths, 40);
        foreach ($filas as [$cells, $anchos, $min]) {
            $this->fila($cells, $anchos, $min, $nueva);
        }
    }

    private function resumen(): void
    {
        $this->lineHeight = 9.7;
        $widths = [255, 790, 123];
        $nueva = function () use ($widths) {
            $this->pagina('RESUMEN DE CARGA DOCENTE | Total programado: '.$this->data['totalGeneralHoras'].' h');
            $this->fila(array_map(fn ($s) => $this->celda($s, '', [226,232,240], 10), ['PROFESOR', 'MATERIAS PROGRAMADAS', 'HORAS']), $widths, 27);
        };
        $nueva();
        foreach ($this->data['resumenDocentes'] as $row) {
            $materias = $row['materias']->map(fn ($m) => $m['nombre'].($m['clave'] ? ' ('.$m['clave'].')' : '').' · '.$m['licenciatura'])->implode("\n");
            $this->fila([
                $this->celda($row['nombre'], '', $this->rgb($row['color']), 9.2, 'L', $this->contraste($this->rgb($row['color']))),
                $this->celda('', $materias ?: 'Sin materias', [255,255,255], 9.2, 'L'),
                $this->celda($row['total_horas'].' h', '', [248,250,252], 10),
            ], $widths, 24, $nueva);
        }
    }

    private function celda(string $titulo, string $detalle, array $fondo, float $size, string $align = 'C', ?array $tinta = null): array
    {
        return compact('titulo', 'detalle', 'fondo', 'size', 'align', 'tinta');
    }

    private function lineasFila(array $cells, array $widths): array
    {
        $lines = [];
        foreach ($cells as $i => $cell) {
            $lines[$i] = array_merge(
                $this->lineas($cell['titulo'], $widths[$i]-10, $cell['size'], 'B'),
                $this->lineas($cell['detalle'], $widths[$i]-10, max(6.2, $cell['size']-0.8), '')
            );
        }
        return $lines;
    }

    private function alturaFila(array $cells, array $widths, float $minHeight): float
    {
        return max($minHeight, max(array_map('count', $this->lineasFila($cells, $widths)))*$this->lineHeight+8);
    }

    private function fila(array $cells, array $widths, float $minHeight, ?callable $nueva = null): void
    {
        $p = $this->pdf;
        $lines = $this->lineasFila($cells, $widths);
        $count = max(array_map('count', $lines));
        $height = max($minHeight, $count*$this->lineHeight+8);
        if ($nueva && $p->GetY()+$height > self::BOTTOM) {
            $nueva();
        }
        // Una fila excepcionalmente larga se divide sin descartar texto.
        $offset = 0;
        do {
            $available = self::BOTTOM-$p->GetY();
            $take = min(max(1, (int) floor(($available-8)/$this->lineHeight)), max(1, $count-$offset));
            $h = min($available, max($minHeight, $take*$this->lineHeight+8));
            $x = self::LEFT;
            $y = $p->GetY();
            foreach ($cells as $i => $cell) {
                $w = $widths[$i];
                $p->SetFillColor(...$cell['fondo']);
                $p->SetDrawColor(203, 213, 225);
                $p->Rect($x, $y, $w, $h, 'DF');
                $segment = array_slice($lines[$i], $offset, $take);
                $ty = $y + max(4, ($h-count($segment)*$this->lineHeight)/2);
                foreach ($segment as [$text, $fontSize, $style]) {
                    $p->SetFont('Helvetica', $style, $fontSize);
                    $p->SetTextColor(...($cell['tinta'] ?? ($style === 'B' ? [15,23,42] : [51,65,85])));
                    $p->SetXY($x+5, $ty);
                    $p->Cell($w-10, $this->lineHeight, $text, 0, 0, $cell['align']);
                    $ty += $this->lineHeight;
                }
                $x += $w;
            }
            $p->SetXY(self::LEFT, $y+$h);
            $offset += $take;
            if ($offset < $count && $nueva) {
                $nueva();
            }
        } while ($offset < $count && $nueva);
    }

    private function lineas(string $text, float $width, float $size, string $style): array
    {
        if ($text === '') return [];
        $p = $this->pdf;
        $p->SetFont('Helvetica', $style, $size);
        $encoded = $this->texto($text);
        // Evitar palabras partidas por una sola letra en columnas estrechas.
        $maxWord = 0.0;
        foreach (preg_split('/\s+/', trim($encoded)) as $word) {
            $maxWord = max($maxWord, $p->GetStringWidth($word));
        }
        if ($maxWord > $width) {
            $size = min($size, max(6.2, $size * $width / $maxWord - .05));
            $p->SetFont('Helvetica', $style, $size);
        }
        $result = [];
        foreach (explode("\n", $encoded) as $paragraph) {
            $line = '';
            foreach (preg_split('/\s+/', trim($paragraph)) as $word) {
                $candidate = $line === '' ? $word : $line.' '.$word;
                if ($p->GetStringWidth($candidate) <= $width) {
                    $line = $candidate;
                    continue;
                }
                if ($line !== '') $result[] = [$line, $size, $style];
                $line = '';
                foreach (str_split($word) as $char) {
                    if ($p->GetStringWidth($line.$char) > $width && $line !== '') {
                        $result[] = [$line, $size, $style];
                        $line = '';
                    }
                    $line .= $char;
                }
            }
            if ($line !== '') $result[] = [$line, $size, $style];
        }
        return $result;
    }

    private function texto(string $text): string
    {
        $convertido = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        return $convertido === false ? '' : $convertido;
    }

    private function rgb(?string $hex): array
    {
        $hex = ltrim($hex ?? '', '#');
        if (preg_match('/^[a-f0-9]{3}$/i', $hex)) $hex = preg_replace('/(.)/', '$1$1', $hex);
        if (!preg_match('/^[a-f0-9]{6}$/i', $hex)) $hex = 'cbd5e1';
        return array_map('hexdec', str_split($hex, 2));
    }

    private function contraste(array $rgb): array
    {
        $linear = array_map(static function ($v) {
            $v /= 255;
            return $v <= .04045 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4;
        }, $rgb);
        $l = .2126*$linear[0] + .7152*$linear[1] + .0722*$linear[2];
        return $l > .179 ? [0,0,0] : [255,255,255];
    }

    private function horaEtiqueta(string $hora): string
    {
        $partes = array_map('trim', explode('-', $hora, 2));
        if (count($partes) !== 2) return strtoupper($hora);
        $inicio = strtotime($partes[0]);
        $fin = strtotime($partes[1]);
        return $inicio === false || $fin === false ? strtoupper($hora) : date('H:i', $inicio).' - '.date('H:i', $fin);
    }

    private function esReceso(string $hora): bool
    {
        $parts = array_map('trim', explode('-', $hora, 2));
        return count($parts) === 2 && strtotime($parts[0]) !== false && strtotime($parts[1]) !== false && date('H:i', strtotime($parts[0])) === '10:00' && date('H:i', strtotime($parts[1])) === '10:30';
    }
}
