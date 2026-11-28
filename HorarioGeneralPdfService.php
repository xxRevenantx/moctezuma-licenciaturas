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
    private const LINE = 13;

    private FPDF $pdf;
    private array $data;

    public function bloques(Collection $columnas, string $modo): Collection
    {
        if ($modo === 'compacto') {
            return $columnas->chunk(8)->values();
        }

        return $columnas->groupBy('cuatrimestre_id')->flatMap(fn ($grupo) => $grupo->chunk(5))->values();
    }

    public function generar(array $data): string
    {
        $this->data = $data;
        $this->pdf = new class('L', 'pt', [792, 1224]) extends FPDF {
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
        $p->Cell(1056, 14, $this->texto('Versión '. $this->data['modo'].'  |  Generado: '.$this->data['fechaGeneracion']->format('d/m/Y H:i')), 0, 1, 'C');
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
        $size = $compacto ? 9 : 10.5;
        $widths = [104, ...array_fill(0, $bloque->count(), (self::WIDTH - 104) / $bloque->count())];
        $titulo = ($compacto ? 'Horario consolidado' : $bloque->first()['cuatrimestre'].'° CUATRIMESTRE').' | Bloque '.$numero.' · '.$bloque->count().' grupos';
        $headers = [$this->celda('HORA', '', [226, 232, 240], 10)];
        foreach ($bloque as $col) {
            $headers[] = $this->celda($col['licenciatura_corta'], $col['cuatrimestre'].'° · Gen. '.$col['generacion'], [226, 232, 240], $size);
        }
        $nueva = function () use ($titulo, $headers, $widths) {
            $this->pagina($titulo);
            $this->fila($headers, $widths, 44);
        };
        $nueva();
        $horas = $this->data['horasUnicas'];
        $recesoExplicito = $horas->contains(fn ($h) => $this->esReceso($h));
        foreach ($horas as $hora) {
            $cells = [$this->celda(strtoupper($hora), '', [248, 250, 252], 9)];
            foreach ($bloque as $col) {
                $item = $this->data['celdas']->get($hora.'|'.$col['clave']);
                $prof = $item?->asignacionMateria?->profesor;
                $materia = $item?->asignacionMateria?->materia;
                $cells[] = $item ? $this->celda($materia?->nombre ?? 'Materia no disponible', $prof ? trim($prof->nombre.' '.$prof->apellido_paterno.' '.$prof->apellido_materno) : 'SIN PROFESOR', $this->pastel($prof?->color), $size) : $this->celda('—', '', [255,255,255], $size);
            }
            if ($this->esReceso($hora) && ! $this->data['celdas']->keys()->contains(fn ($key) => str_starts_with($key, $hora.'|'))) {
                $this->fila([$cells[0], $this->celda('RECESO', '', [241,245,249], 10)], [104, self::WIDTH-104], 24, $nueva);
            } else {
                $this->fila($cells, $widths, 48, $nueva);
            }
            $fin = strtotime(trim(explode('-', $hora, 2)[1] ?? ''));
            if (! $recesoExplicito && $fin !== false && date('H:i', $fin) === '10:00') {
                $this->fila([$this->celda('10:00AM-10:30AM', '', [226,232,240], 9), $this->celda('RECESO', '', [241,245,249], 10)], [104, self::WIDTH-104], 24, $nueva);
            }
        }
    }

    private function resumen(): void
    {
        $widths = [255, 790, 123];
        $nueva = function () use ($widths) {
            $this->pagina('RESUMEN DE CARGA DOCENTE | Total programado: '.$this->data['totalGeneralHoras'].' h');
            $this->fila(array_map(fn ($s) => $this->celda($s, '', [226,232,240], 10), ['PROFESOR', 'MATERIAS PROGRAMADAS', 'HORAS']), $widths, 30);
        };
        $nueva();
        foreach ($this->data['resumenDocentes'] as $row) {
            $materias = $row['materias']->map(fn ($m) => $m['nombre'].($m['clave'] ? ' ('.$m['clave'].')' : '').' · '.$m['licenciatura'])->implode("\n");
            $this->fila([
                $this->celda($row['nombre'], '', $this->pastel($row['color']), 10, 'L'),
                $this->celda('', $materias ?: 'Sin materias', [255,255,255], 10, 'L'),
                $this->celda($row['total_horas'].' h', '', [248,250,252], 11),
            ], $widths, 30, $nueva);
        }
    }

    private function celda(string $titulo, string $detalle, array $fondo, float $size, string $align = 'C'): array
    {
        return compact('titulo', 'detalle', 'fondo', 'size', 'align');
    }

    private function fila(array $cells, array $widths, float $minHeight, ?callable $nueva = null): void
    {
        $p = $this->pdf;
        $lines = [];
        foreach ($cells as $i => $cell) {
            $lines[$i] = array_merge(
                $this->lineas($cell['titulo'], $widths[$i]-12, $cell['size'], 'B'),
                $this->lineas($cell['detalle'], $widths[$i]-12, max(8, $cell['size']-1), '')
            );
        }
        $count = max(array_map('count', $lines));
        $height = max($minHeight, $count*self::LINE+12);
        if ($nueva && $p->GetY()+$height > self::BOTTOM) {
            $nueva();
        }
        // Una fila excepcionalmente larga se divide sin descartar texto.
        $offset = 0;
        do {
            $available = self::BOTTOM-$p->GetY();
            $take = min(max(1, (int) floor(($available-12)/self::LINE)), max(1, $count-$offset));
            $h = min($available, max($minHeight, $take*self::LINE+12));
            $x = self::LEFT;
            $y = $p->GetY();
            foreach ($cells as $i => $cell) {
                $w = $widths[$i];
                $p->SetFillColor(...$cell['fondo']);
                $p->SetDrawColor(203, 213, 225);
                $p->Rect($x, $y, $w, $h, 'DF');
                $segment = array_slice($lines[$i], $offset, $take);
                $ty = $y + max(4, ($h-count($segment)*self::LINE)/2);
                foreach ($segment as [$text, $fontSize, $style]) {
                    $p->SetFont('Helvetica', $style, $fontSize);
                    $p->SetTextColor(...($style === 'B' ? [15,23,42] : [51,65,85]));
                    $p->SetXY($x+5, $ty);
                    $p->Cell($w-10, self::LINE, $text, 0, 0, $cell['align']);
                    $ty += self::LINE;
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
        $result = [];
        foreach (explode("\n", $this->texto($text)) as $paragraph) {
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

    private function pastel(?string $hex): array
    {
        $hex = ltrim($hex ?? '', '#');
        if (preg_match('/^[a-f0-9]{3}$/i', $hex)) $hex = preg_replace('/(.)/', '$1$1', $hex);
        if (!preg_match('/^[a-f0-9]{6}$/i', $hex)) $hex = 'cbd5e1';
        return array_map(fn ($v) => (int) round(hexdec($v)*.24+255*.76), str_split($hex, 2));
    }

    private function esReceso(string $hora): bool
    {
        $parts = array_map('trim', explode('-', $hora, 2));
        return count($parts) === 2 && strtotime($parts[0]) !== false && strtotime($parts[1]) !== false && date('H:i', strtotime($parts[0])) === '10:00' && date('H:i', strtotime($parts[1])) === '10:30';
    }
}
