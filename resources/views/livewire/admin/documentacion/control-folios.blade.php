<div class="space-y-5 pb-8">
    <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <div class="flex items-center gap-3">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-[#006492]/10 text-[#006492] dark:bg-sky-950 dark:text-sky-300"><flux:icon.clipboard-document-list class="size-6" /></div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-widest text-[#006492] dark:text-sky-300">Documentación · Control escolar</p>
                <h1 class="mt-1 text-2xl font-extrabold text-slate-900 dark:text-white">Control de folios <span class="text-xs font-bold text-[#006492] dark:text-sky-300">PRO 2.0</span></h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Seguimiento de folios por generación, con prioridad para generaciones concluidas.</p>
            </div>
        </div>
        <button type="button" wire:click="actualizar" wire:loading.attr="disabled" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
            <flux:icon.arrow-path class="size-4" /><span wire:loading.remove wire:target="actualizar">Actualizar</span><span wire:loading wire:target="actualizar">Actualizando…</span>
        </button>
    </section>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-3 2xl:grid-cols-7">
        @foreach([
            ['todos', 'Inscripciones', 'text-slate-800 dark:text-slate-100', 'Universo filtrado'],
            ['registrado', 'Sin duplicados', 'text-emerald-700 dark:text-emerald-300', 'Folio registrado y único'],
            ['duplicado', 'Duplicados', 'text-rose-700 dark:text-rose-300', 'Alumnos con folio repetido'],
            ['faltantes', 'Sin folio', 'text-[#006492] dark:text-sky-300', 'Total por atender'],
            ['vencido', 'Con alerta', 'text-rose-700 dark:text-rose-300', 'Egresados o generación concluida'],
            ['pendiente', 'Pendientes', 'text-amber-700 dark:text-amber-300', 'Generación no concluida'],
            ['revision', 'Por verificar', 'text-slate-600 dark:text-slate-300', 'Cierre no confirmado'],
        ] as [$clave, $titulo, $color, $detalle])
            <button type="button" wire:click="seleccionarEstado('{{ $clave }}')" wire:loading.attr="disabled" aria-pressed="{{ $estado === $clave ? 'true' : 'false' }}" @class(['min-w-0 rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:border-sky-400 dark:bg-slate-900', 'border-sky-500 ring-1 ring-sky-500' => $estado === $clave, 'border-slate-200 dark:border-slate-700' => $estado !== $clave])>
                <span class="block text-xs font-semibold text-slate-500 dark:text-slate-400">{{ $titulo }}</span>
                <span class="mt-1 block text-3xl font-extrabold tabular-nums {{ $color }}">{{ number_format($resumen[$clave]) }}</span>
                <span class="mt-1 block text-[11px] text-slate-500 dark:text-slate-400">{{ $detalle }}</span>
            </button>
        @endforeach
    </div>

    @if($resumen['vencido'] > 0)
        <div role="status" class="flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-200">
            <flux:icon.exclamation-triangle class="mt-0.5 size-5 shrink-0" />
            <div><strong>{{ $resumen['vencido'] }} alumno(s) requieren atención prioritaria.</strong> El folio no está capturado y la generación concluyó o el alumno está marcado como egresado. Esto no acredita por sí mismo la emisión de un certificado.</div>
        </div>
    @endif

    @if($mensaje !== '')
        <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ $mensaje }}</div>
    @endif
    @if($resumen['duplicado'] > 0)
        <div class="rounded-xl border border-rose-200 bg-white p-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-slate-900 dark:text-rose-300"><strong>{{ $resumen['duplicado'] }} alumno(s) con folio duplicado.</strong> La comparación incluye todas las inscripciones, incluso bajas y otras licenciaturas.</div>
    @endif
    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <flux:input label="Buscar estudiante" wire:model.live.debounce.350ms="search" placeholder="Nombre, matrícula o folio" />
            <flux:select label="Licenciatura" wire:model.live="licenciaturaId">
                <option value="">Todas las licenciaturas</option>
                @foreach($licenciaturas as $l)<option value="{{ $l->id }}">{{ $l->nombre }}</option>@endforeach
            </flux:select>
            <flux:select label="Modalidad" wire:model.live="modalidadId">
                <option value="">Todas las modalidades</option>
                @foreach($modalidades as $m)<option value="{{ $m->id }}">{{ $m->nombre }}</option>@endforeach
            </flux:select>
            <flux:select label="Generación" wire:model.live="generacionId">
                <option value="">Todas las generaciones</option>
                @foreach($generaciones as $g)<option value="{{ $g->id }}">{{ $g->generacion }}</option>@endforeach
            </flux:select>
        </div>
        <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
            <div class="w-full sm:w-64">
                <flux:select label="Estado de folio" wire:model.live="estado">
                    <option value="faltantes">Todos los faltantes</option><option value="vencido">Con alerta prioritaria</option><option value="pendiente">Pendientes</option><option value="revision">Calendario por verificar</option><option value="registrado">Con folio sin duplicados</option><option value="duplicado">Folios duplicados</option><option value="todos">Todos los registros</option>
                </flux:select>
            </div>
            <div class="w-full sm:w-64">
                <flux:select label="Situación del alumno" wire:model.live="bajas">
                    <option value="excluir">Activos y egresados (sin bajas)</option><option value="incluir">Incluir bajas e inactivos</option><option value="solo">Solo bajas e inactivos</option>
                </flux:select>
            </div>
            <div class="flex flex-wrap gap-2" wire:loading.class="opacity-50 pointer-events-none" wire:target="search,licenciaturaId,modalidadId,generacionId,estado,bajas,limpiar,seleccionarEstado">
                @foreach(['pdf'=>'PDF','word'=>'Word','excel'=>'Excel'] as $formato => $texto)
                    <a href="{{ route('admin.control-folios.exportar', ['formato'=>$formato, ...$filtrosExportacion]) }}" @if($formato === 'pdf') target="_blank" rel="noopener" @endif class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#006492] hover:bg-sky-50 dark:border-slate-700 dark:text-sky-300 dark:hover:bg-slate-800" title="Exportar todos los resultados filtrados">{{ $texto }}</a>
                @endforeach
            </div>
            <button type="button" wire:click="limpiar" wire:loading.attr="disabled" class="rounded-lg border border-slate-200 px-4 py-2 text-xs font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">Limpiar filtros</button>
        </div>
    </section>

    @if(count($captura))
        <section class="rounded-2xl border border-sky-200 bg-white p-5 shadow-sm dark:border-sky-900 dark:bg-slate-900" wire:key="panel-captura" x-data x-init="$nextTick(() => $el.scrollIntoView({ behavior: 'smooth', block: 'start' }))">
            <form wire:submit="guardarCaptura">
                <div class="flex items-start justify-between gap-3">
                    <div><h2 class="font-bold text-slate-900 dark:text-white">{{ count($captura) === 1 ? 'Editar folio' : 'Captura masiva de folios' }}</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ count($captura) }} alumno(s). Hasta 10 caracteres por folio. Los campos vacíos no cambian el dato; marca Quitar folio para eliminarlo expresamente.</p></div>
                    <button type="button" wire:click="cancelarCaptura" wire:loading.attr="disabled" class="rounded-lg border px-3 py-2 text-xs">Cancelar</button>
                </div>
                @error('captura') <p role="alert" class="mt-3 rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $message }}</p> @enderror
                <div class="mt-4 max-h-[55vh] overflow-auto divide-y divide-slate-100 dark:divide-slate-700">
                    @foreach($captura as $id => $fila)
                        <div wire:key="captura-{{ $id }}" class="grid items-center gap-3 py-3 sm:grid-cols-[1fr_12rem_9rem]">
                            <div><div class="text-sm font-semibold">{{ $fila['nombre'] }}</div><div class="text-xs text-slate-500 dark:text-slate-400">SEG: {{ $fila['matricula'] ?: '—' }} · {{ $fila['generacion'] }} · {{ ucfirst($fila['situacion']) }} · ID #{{ $id }}</div><div class="text-xs text-slate-500 dark:text-slate-400">Folio actual: {{ trim((string) $fila['folio']) !== '' ? $fila['folio'] : '—' }}</div></div>
                            <div><input aria-label="Nuevo folio de {{ $fila['nombre'] }}" type="text" maxlength="10" wire:model="nuevos.{{ $id }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm uppercase dark:border-slate-600 dark:bg-slate-800" placeholder="Sin cambios" />@error('nuevos.'.$id)<p class="text-xs text-rose-600">{{ $message }}</p>@enderror</div>
                            @if(trim((string) $fila['folio']) !== '')<label class="flex items-center gap-2 text-xs"><input type="checkbox" wire:model="eliminar.{{ $id }}" class="rounded border-slate-300" /> Quitar folio</label>@endif
                        </div>
                    @endforeach
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="submit" wire:loading.attr="disabled" wire:target="guardarCaptura" wire:confirm="¿Confirmas guardar los cambios de folio? Los campos marcados para quitar se eliminarán." class="rounded-xl bg-[#006492] px-4 py-2 text-sm font-semibold text-white hover:bg-sky-800 disabled:opacity-50"><span wire:loading.remove wire:target="guardarCaptura">Guardar cambios</span><span wire:loading wire:target="guardarCaptura">Validando y guardando…</span></button></div>
            </form>
        </section>
    @endif
    <section class="relative overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4 dark:border-slate-700">
            <div><h2 class="font-bold text-slate-900 dark:text-white">Detalle de alumnos</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $alumnos->total() }} resultados · alertas prioritarias primero</p></div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" wire:click="seleccionarPagina" wire:loading.attr="disabled" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold dark:border-slate-700">Seleccionar página</button>
                <button type="button" wire:click="seleccionarFiltrados" wire:loading.attr="disabled" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold dark:border-slate-700" title="Hasta 100 alumnos de todos los resultados filtrados">Seleccionar filtrados</button>
                <button type="button" wire:click="$set('seleccion', [])" class="rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700">Limpiar selección</button>
                <button type="button" wire:click="abrirCaptura" wire:loading.attr="disabled" @disabled(!count($seleccion) || count($captura)) class="rounded-lg bg-[#006492] px-3 py-2 text-xs font-bold text-white disabled:opacity-40">Editar seleccionados ({{ count($seleccion) }})</button>
            </div>
            @error('seleccion') <p role="alert" class="w-full text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>
        <div wire:loading.flex wire:target="search,licenciaturaId,modalidadId,generacionId,estado,bajas,limpiar,seleccionarEstado,actualizar,gotoPage,nextPage,previousPage,guardarCaptura" class="absolute inset-0 z-10 items-center justify-center bg-white/75 backdrop-blur-[1px] dark:bg-slate-900/75" role="status">
            <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-[#006492] shadow-sm dark:border-slate-700 dark:bg-slate-900 dark:text-sky-300"><flux:icon.arrow-path class="size-5 animate-spin" /> Consultando folios…</div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[850px] text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold text-slate-500 dark:bg-slate-800 dark:text-slate-300"><tr><th scope="col" class="px-3 py-3">Selección</th><th scope="col" class="px-5 py-3">Alumno / matrícula</th><th scope="col" class="px-4 py-3">Licenciatura / modalidad</th><th scope="col" class="px-4 py-3">Generación</th><th scope="col" class="px-4 py-3">Folio</th><th scope="col" class="px-4 py-3">Estado / motivo</th><th scope="col" class="px-4 py-3">Acción</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($alumnos as $alumno)
                        @php
                            $fin = $calendario[$alumno->generacion_id]['termino'] ?? null;
                            $etiqueta = match($alumno->estado_folio) {'vencido'=>'Con alerta','pendiente'=>'Pendiente','revision'=>'Por verificar','duplicado'=>'Duplicado',default=>'Registrado'};
                            $tono = match($alumno->estado_folio) {'vencido','duplicado'=>'bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300','pendiente'=>'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-300','revision'=>'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',default=>'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'};
                            $motivo = match($alumno->estado_folio) {'vencido'=>$alumno->egresado === 'true' ? 'Egresado sin folio' : ($fin ? 'Terminó el noveno cuatrimestre' : 'Año final de generación transcurrido'), 'pendiente'=>'Generación no concluida', 'revision'=>'Falta confirmar fecha de cierre','duplicado'=>$alumno->coincidencias_folio.' inscripciones comparten el folio',default=>'Folio capturado'};
                        @endphp
                        <tr wire:key="folio-{{ $alumno->id }}" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/60">
                            <td class="px-3 py-3"><input type="checkbox" aria-label="Seleccionar alumno {{ $alumno->id }}" value="{{ $alumno->id }}" wire:model.live="seleccion" class="rounded border-slate-300" /></td><td class="px-5 py-3"><div class="font-semibold text-slate-900 dark:text-white">{{ trim($alumno->apellido_paterno.' '.$alumno->apellido_materno.' '.$alumno->nombre) }}</div><div class="mt-1 text-xs text-slate-500 dark:text-slate-400"><span class="font-semibold {{ $alumno->situacion === 'baja' ? 'text-rose-600' : '' }}">{{ ucfirst($alumno->situacion) }}</span> · SEG: {{ $alumno->matricula ?: '—' }} · ID: {{ $alumno->matricula_interna ?: '—' }}</div></td>
                            <td class="px-4 py-3"><div>{{ $alumno->licenciatura ?? 'Sin licenciatura' }}</div><div class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $alumno->modalidad ?? 'Sin modalidad' }}</div></td>
                            <td class="whitespace-nowrap px-4 py-3"><div class="font-semibold">{{ $alumno->generacion ?? 'Sin generación' }}</div><div class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $fin ? 'Fin: '.\Illuminate\Support\Carbon::parse($fin)->format('d/m/Y') : 'Sin fecha final' }}</div></td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs">{{ trim((string) $alumno->folio) !== '' ? $alumno->folio : '— Sin folio' }}</td>
                            <td class="px-4 py-3"><span class="inline-flex rounded-md px-2 py-1 text-xs font-semibold {{ $tono }}">{{ $etiqueta }}</span><div class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $motivo }}</div></td>
                            <td class="px-4 py-3"><button type="button" wire:click="abrirCaptura({{ $alumno->id }})" wire:loading.attr="disabled" @disabled(count($captura)) class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[#006492] hover:bg-sky-50 disabled:opacity-40 dark:border-slate-700 dark:text-sky-300 dark:hover:bg-slate-800">Editar</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-12 text-center text-sm text-slate-500 dark:text-slate-400"><flux:icon.clipboard-document-list class="mx-auto mb-2 size-8 text-slate-300" />No hay alumnos que coincidan con los filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-4 dark:border-slate-700">{{ $alumnos->links() }}</div>
    </section>
    <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400">Criterio: se utiliza el término del noveno cuatrimestre; si no está disponible, se compara el año final de la generación. Si termina este año y no hay fecha, se marca para verificar. Las bajas e inactivos se excluyen por defecto. Los duplicados se buscan en toda la institución; el sistema no asigna folios oficiales automáticamente.</p>
</div>
