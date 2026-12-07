<!doctype html>
<html lang="es"><head><meta charset="utf-8"><title>Control de matrículas</title><style>
@page { margin: 26px 26px 40px; }
body { font-family: DejaVu Sans,sans-serif; font-size: 8px; color: #24364b; }
h1 { font-size: 17px; color: #006492; margin: 4px 0 8px; } .institucion {font-size: 11px; font-weight:bold;color:#006492;} .meta{font-size:9px;margin-bottom:12px;color:#475569;}
table { width:100%;border-collapse:collapse;table-layout:fixed; } thead {display:table-header-group;} th {background:#006492;color:white;font-size:8px;text-align:left;} th,td {border:1px solid #cbd5e1;padding:5px 3px;overflow-wrap:break-word;word-wrap:break-word;vertical-align:top;} tr{page-break-inside:avoid;} tbody tr:nth-child(even){background:#f1f5f9;} .alerta{font-weight:bold;color:#be123c;} .footer{position:fixed;bottom:-24px;left:0;right:0;border-top:1px solid #cbd5e1;padding-top:4px;font-size:8px;color:#64748b;}
</style></head><body><div class="institucion">{{ $institucion }} · C.C.T. {{ $cct }}</div><h1>CONTROL DE MATRÍCULAS PRO 2.0</h1><div class="meta">{{ $descripcion }}</div>
<div class="meta"><strong>{{ $estadisticas }}</strong>@foreach($grupos as $grupo)<div>{{ $grupo }}</div>@endforeach</div><table><thead><tr>@foreach($encabezados as $i=>$titulo)<th style="width:{{ [3,15,10,10,8,12,7,7,5,6,6,11][$i] }}%">{{ $titulo }}</th>@endforeach</tr></thead><tbody>
@forelse($filas as $fila)<tr>@foreach($fila as $i=>$valor)<td class="{{ $i===11 && $valor !== 'SEG válida' ? 'alerta' : '' }}">{{ $valor === '' ? '—' : $valor }}</td>@endforeach</tr>@empty<tr><td colspan="12">No hay registros para los filtros seleccionados.</td></tr>@endforelse
</tbody></table><div class="footer">Control escolar · Reporte de control de matrículas. Los diagnósticos pueden superponerse.</div></body></html>
