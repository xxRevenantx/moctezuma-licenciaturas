<div
    x-data="{
        pdf: false,
        pdfUrl: 'about:blank',
        pdfLoaded: false,
        pdfTitulo: 'Horario General',
        eliminar: false,
        compacto: false,
        docenteActivo: '',
        tooltip: null,
        tooltipX: 0,
        tooltipY: 0,
        resaltarDocente(id) { if (id) this.docenteActivo = this.docenteActivo === id ? '' : id; },
        mostrarTooltip(el) {
            const rect = el.getBoundingClientRect();
            this.tooltip = { ...el.dataset };
            this.$nextTick(() => {
                if (!this.tooltip || !this.$refs.detalleClase) return;
                const panel = this.$refs.detalleClase;
                const w = panel.offsetWidth, h = panel.offsetHeight;
                this.tooltipX = Math.max(8, Math.min(rect.left + (rect.width - w) / 2, window.innerWidth - w - 8));
                this.tooltipY = Math.max(8, Math.min(rect.bottom + 8 + h > window.innerHeight ? rect.top - h - 8 : rect.bottom + 8, window.innerHeight - h - 8));
            });
        },
        ocultarTooltip() { this.tooltip = null; },
        moverMatriz(dir) { this.ocultarTooltip(); this.$refs.matrizHorarios?.scrollBy({ left: dir * Math.max(220, this.$refs.matrizHorarios.clientWidth * .75), behavior: 'smooth' }); },
        irGrupo(key) {
            const cont = this.$refs.matrizHorarios;
            if (!cont || !key) return;
            const col = Array.from(cont.querySelectorAll('[data-grupo-col]')).find(el => el.dataset.grupoCol === key);
            if (col) cont.scrollTo({ left: Math.max(0, cont.scrollLeft + col.getBoundingClientRect().left - cont.getBoundingClientRect().left - 120), behavior: 'smooth' });
        },
        abrirPdf(url, titulo = 'Horario General') {
            if (!url) return;
            this.ocultarTooltip();
            this.pdfLoaded = false;
            this.pdfUrl = url;
            this.pdfTitulo = titulo;
            this.pdf = true;
            document.documentElement.classList.add('overflow-hidden');
        },
        cerrarPdf() {
            this.pdf = false;
            this.pdfLoaded = false;
            this.pdfUrl = 'about:blank';
            this.pdfTitulo = 'Horario General';
            document.documentElement.classList.remove('overflow-hidden');
        }
    }"
    x-on:abrir-eliminar-horario-general.window="eliminar=true"
    x-on:cerrar-eliminar-horario-general.window="eliminar=false"
    x-on:horario-general-ok.window="Swal.fire({icon:'success',title:'Listo',text:$event.detail.message,timer:2600,showConfirmButton:false})"
    x-on:horario-general-error.window="Swal.fire({icon:'error',title:'No se pudo continuar',text:$event.detail.message})"
    x-on:resize.window="ocultarTooltip()"
    x-on:scroll.window="ocultarTooltip()"
    x-on:keydown.escape.window="ocultarTooltip()"
    x-cloak
    class="min-w-0 space-y-4"
>
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-neutral-800 dark:bg-neutral-900">
        <div class="h-1.5 bg-gradient-to-r from-[#006492] via-sky-500 to-[#88AC2E]"></div>
        <div class="p-4 sm:p-5">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-xl font-black text-slate-900 dark:text-white">Horario General Semiescolarizado</h2>
                        <span class="rounded-full bg-sky-50 px-3 py-1 text-xs font-bold text-[#006492] ring-1 ring-sky-200 dark:bg-sky-950/30 dark:text-sky-300 dark:ring-sky-900">{{ $ciclo_escolar }} · {{ $periodo_escolar }}</span>
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600 dark:bg-neutral-800 dark:text-slate-300">{{ $columnasUnicas->count() }} grupos</span>
                    </div>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Consulta la programación académica, identifica docentes y exporta los resultados de tus filtros.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <flux:button
                        type="button"
                        variant="primary"
                        class="cursor-pointer"
                        wire:loading.attr="disabled"
                        :disabled="$horarios->isEmpty()"
                        data-url="{{ $pdfCompacto }}"
                        x-on:click.prevent="abrirPdf($el.dataset.url, 'Horario general consolidado · Doble carta')"
                    >PDF general · Doble carta</flux:button>
                    <flux:button
                        type="button"
                        variant="filled"
                        class="cursor-pointer"
                        wire:loading.attr="disabled"
                        :disabled="$horarios->isEmpty()"
                        data-url="{{ $pdfLegible }}"
                        x-on:click.prevent="abrirPdf($el.dataset.url, 'Horario por cuatrimestre')"
                    >PDF por cuatrimestre</flux:button>
                    <flux:button variant="danger" wire:click="abrirEliminarHorario" class="cursor-pointer">Administrar eliminación</flux:button>
                </div>
            </div>

            <div class="mt-5 grid grid-cols-2 gap-3 xl:grid-cols-4">
                @foreach ([['Grupos visibles', $columnasUnicas->count(), 'Programación filtrada'], ['Docentes', $totalDocentes, 'Con horario asignado'], ['Bloques', $horarios->count(), 'Registros programados'], ['Carga programada', $totalHoras.' h', 'Duración acumulada']] as [$label, $value, $detail])
                    <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-3 sm:p-4 dark:border-neutral-700 dark:bg-neutral-800">
                        <div class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ $label }}</div>
                        <div class="mt-1 text-2xl font-bold tabular-nums tracking-tight text-[#006492] dark:text-sky-300">{{ $value }}</div>
                        <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">{{ $detail }}</div>
                    </div>
                @endforeach
            </div>
            <div x-on:change="docenteActivo=''; ocultarTooltip()" class="mt-5 grid gap-3 md:grid-cols-2 xl:grid-cols-6">
                <flux:select wire:model.live="ciclo_escolar" label="Ciclo escolar">
                    @foreach($opciones['ciclos'] as $ciclo)
                        <flux:select.option value="{{ $ciclo }}">{{ $ciclo }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="periodo_escolar" label="Periodo">
                    @foreach($opciones['periodos'] as $periodo)
                        <flux:select.option value="{{ $periodo }}">{{ $periodo }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="filtrar_cuatrimestre" label="Cuatrimestre">
                    <flux:select.option value="">Todos</flux:select.option>
                    @foreach($opciones['cuatrimestres'] as $op)
                        <flux:select.option value="{{ $op['id'] }}">{{ $op['nombre'] }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="filtrar_licenciatura" label="Licenciatura">
                    <flux:select.option value="">Todas</flux:select.option>
                    @foreach($opciones['licenciaturas'] as $op)
                        <flux:select.option value="{{ $op['id'] }}">{{ $op['nombre'] }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="filtrar_generacion" label="Generación">
                    <flux:select.option value="">Todas</flux:select.option>
                    @foreach($opciones['generaciones'] as $op)
                        <flux:select.option value="{{ $op['id'] }}">{{ $op['nombre'] }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div x-on:input="docenteActivo=''">
                    <flux:input wire:model.live.debounce.300ms="busqueda" x-on:input="docenteActivo=''; ocultarTooltip()" label="Buscar" placeholder="Materia, profesor o licenciatura" maxlength="150" icon="magnifying-glass" />
                </div>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap gap-2">
                    @foreach($opciones['cuatrimestres'] as $op)
                        <button type="button" wire:click="$set('filtrar_cuatrimestre','{{ $op['id'] }}')" x-on:click="docenteActivo=''" class="cursor-pointer rounded-full border px-3 py-1.5 text-xs font-bold transition {{ (string)$filtrar_cuatrimestre === (string)$op['id'] ? 'border-[#006492] bg-[#006492] text-white' : 'border-slate-200 bg-white text-slate-600 hover:border-sky-300 dark:border-neutral-700 dark:bg-neutral-900 dark:text-slate-300' }}">{{ $op['nombre'] }}</button>
                    @endforeach
                </div>
                <flux:button wire:click="limpiarFiltros" x-on:click="docenteActivo=''" variant="ghost" class="cursor-pointer">Limpiar filtros</flux:button>
            </div>
        </div>
    </section>

    <div class="relative">
    <div wire:loading.flex role="status" aria-live="polite" class="absolute inset-x-0 top-0 z-40 items-center gap-2 rounded-xl border border-sky-200 bg-white/95 px-4 py-3 text-sm font-semibold text-[#006492] shadow dark:border-sky-900 dark:bg-neutral-900 dark:text-sky-300">
        <span class="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent"></span> Actualizando programación…
    </div>
    <div wire:loading.class="opacity-50 pointer-events-none" class="space-y-4 transition-opacity">
    @if($horarios->isEmpty())
        <section class="rounded-2xl border border-amber-200 bg-amber-50 p-8 text-center text-amber-800 dark:border-amber-900 dark:bg-amber-950/20 dark:text-amber-300">
            No hay horarios semiescolarizados para los filtros seleccionados.
        </section>
    @else
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-neutral-800 dark:bg-neutral-900">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4 dark:border-neutral-800">
                <div><h3 class="font-bold text-slate-900 dark:text-white">Matriz de horarios</h3><p class="text-xs text-slate-500">Pasa el cursor o enfoca una materia para consultar su detalle. Pulsa una clase o un docente para resaltar sus bloques.</p></div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" x-show="docenteActivo !== ''" x-on:click="docenteActivo=''" class="rounded-lg border border-sky-200 px-3 py-2 text-xs font-semibold text-[#006492] dark:text-sky-300">Quitar resaltado</button>
                    <button type="button" x-on:click="compacto=!compacto" :aria-pressed="compacto" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 dark:border-neutral-700 dark:text-slate-200" x-text="compacto ? 'Vista amplia' : 'Vista compacta'"></button>
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-2 dark:border-neutral-800 dark:bg-neutral-800">
                <div class="flex flex-wrap items-center gap-2">
                    <label for="horario-salto-grupo" class="text-xs font-semibold text-slate-600 dark:text-slate-300">Ir a grupo</label>
                    <select id="horario-salto-grupo" x-on:change="irGrupo($event.target.value)" class="max-w-[260px] rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs dark:border-neutral-700 dark:bg-neutral-900 dark:text-white">
                        <option value="">Seleccionar licenciatura y grado</option>
                        @foreach($columnasUnicas as $col)
                            <option value="{{ $col['clave'] }}">{{ $col['etiqueta'] }}</option>
                        @endforeach
                    </select>
                    <label for="horario-resaltar-docente" class="text-xs font-semibold text-slate-600 dark:text-slate-300">Resaltar docente</label>
                    <select id="horario-resaltar-docente" x-model="docenteActivo" class="max-w-[240px] rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs dark:border-neutral-700 dark:bg-neutral-900 dark:text-white">
                        <option value="">Todos</option>
                        @foreach($horasPorDocente as $docente)
                            @if($docente['id'])<option value="{{ $docente['id'] }}">{{ $docente['nombre'] }}</option>@endif
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center gap-1">
                    <button type="button" x-on:click="moverMatriz(-1)" aria-label="Desplazar a la izquierda" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold dark:border-neutral-700 dark:bg-neutral-900">←</button>
                    <button type="button" x-on:click="moverMatriz(1)" aria-label="Desplazar a la derecha" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold dark:border-neutral-700 dark:bg-neutral-900">→</button>
                </div>
            </div>
            <div x-ref="matrizHorarios" x-on:scroll.passive="ocultarTooltip()" class="max-h-[65vh] overflow-auto" tabindex="0" aria-label="Matriz de horarios con desplazamiento">
                <table class="w-full min-w-max border-separate border-spacing-0 text-[12px]">
                    <thead class="sticky top-0 z-20 bg-slate-100 dark:bg-neutral-800">
                        <tr>
                            <th class="sticky left-0 z-30 min-w-[120px] border-b border-r border-slate-200 bg-slate-100 px-3 py-3 text-left font-black text-slate-700 dark:border-neutral-700 dark:bg-neutral-800 dark:text-white">Hora</th>
                            @foreach($columnasUnicas as $col)
                                <th data-grupo-col="{{ $col['clave'] }}" wire:key="horario-general-col-{{ $col['clave'] }}" class="w-[220px] min-w-[220px] max-w-[220px] border-b border-r border-slate-200 bg-slate-100 px-3 py-3 text-center dark:border-neutral-700 dark:bg-neutral-800" :style="compacto ? 'width:170px;min-width:170px;max-width:170px' : ''">
                                    <div class="font-black text-slate-900 dark:text-white">{{ $col['licenciatura_corta'] }}</div>
                                    <div class="mt-1 text-[11px] font-semibold text-slate-500">{{ $col['cuatrimestre'] }}° CUATRIMESTRE · {{ $col['generacion'] }}</div>
                                    <form action="{{ route('admin.pdf.horario-semiescolarizada') }}" method="GET" target="_blank" class="mt-2">
                                        <input type="hidden" name="licenciatura_id" value="{{ $col['licenciatura_id'] }}">
                                        <input type="hidden" name="modalidad_id" value="2">
                                        <input type="hidden" name="filtrar_generacion" value="{{ $col['generacion_id'] }}">
                                        <input type="hidden" name="filtrar_cuatrimestre" value="{{ $col['cuatrimestre_id'] }}">
                                        <button class="cursor-pointer rounded-lg bg-[#006492] px-2.5 py-1 text-[10px] font-bold text-white hover:bg-[#075a81]">Ver grupo</button>
                                    </form>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($horasUnicas as $hora)
                            @php
                                $partesHora = array_map('trim', explode('-', strtolower((string)$hora), 2));
                                $finTs = isset($partesHora[1]) ? strtotime($partesHora[1]) : false;
                                $insertarReceso = $finTs !== false && date('H:i', $finTs) === '10:00' && !$horasUnicas->contains(fn ($h) => strtolower(trim($h)) === '10:00am-10:30am');
                            @endphp
                            <tr wire:key="horario-general-fila-{{ sha1($hora) }}">
                                <td class="sticky left-0 z-10 border-b border-r border-slate-200 bg-white px-3 py-4 text-center font-black text-slate-700 dark:border-neutral-700 dark:bg-neutral-900 dark:text-slate-200">{{ strtoupper($hora) }}</td>
                                @foreach($columnasUnicas as $col)
                                    @php
                                        $key = app(\App\Services\HorarioGeneralService::class)->claveCelda((string) $hora, $col['cuatrimestre_id'], $col['licenciatura_id'], $col['generacion_id']);
                                        $item = $celdas->get($key);
                                        $prof = $item?->asignacionMateria?->profesor;
                                        $materia = $item?->asignacionMateria?->materia;
                                        $color = app(\App\Services\HorarioGeneralService::class)->colorDocente($prof?->color);
                                        $fondo = app(\App\Services\HorarioGeneralService::class)->colorSuave($prof?->color);
                                        $nombreDocente = $prof ? trim($prof->nombre.' '.$prof->apellido_paterno.' '.$prof->apellido_materno) : 'SIN PROFESOR';
                                        $duracion = app(\App\Services\HorarioGeneralService::class)->minutosRango($hora);
                                    @endphp
                                    <td wire:key="horario-general-celda-{{ sha1($key) }}" class="border-b border-r border-slate-200 p-1.5 text-center align-middle dark:border-neutral-700" data-docente="{{ $prof?->id }}" :class="docenteActivo !== '' && docenteActivo !== $el.dataset.docente ? 'opacity-30' : ''">
                                        @if($item)
                                            <button type="button" class="block w-full rounded-lg border-l-4 px-2 py-2 text-left text-slate-900 transition hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-sky-600" :class="[compacto ? '!py-1' : '', docenteActivo !== '' && docenteActivo === $el.dataset.docente ? 'ring-2 ring-sky-600' : '']" style="background:{{ $fondo }};border-left-color:{{ $color }};"
                                                data-materia="{{ $materia?->nombre ?? 'Materia no disponible' }}" data-clave="{{ $materia?->clave ?? '—' }}" data-profesor="{{ $nombreDocente }}" data-docente="{{ $prof?->id }}" data-grupo="{{ $col['licenciatura'] }} · {{ $col['cuatrimestre'] }}°" data-generacion="{{ $col['generacion'] }}" data-hora="{{ strtoupper($hora) }}" data-duracion="{{ $duracion }} min" data-color="{{ $color }}"
                                                x-on:mouseenter="mostrarTooltip($el)" x-on:mouseleave="ocultarTooltip()" x-on:focus="mostrarTooltip($el)" x-on:blur="ocultarTooltip()" x-on:click="resaltarDocente($el.dataset.docente)" :aria-pressed="!!$el.dataset.docente && docenteActivo === $el.dataset.docente"
                                                aria-label="{{ $materia?->nombre ?? 'Materia no disponible' }}; {{ $nombreDocente }}; {{ $hora }}; {{ $col['licenciatura'] }}; {{ $col['cuatrimestre'] }}°; {{ $duracion }} minutos">
                                                <div class="font-bold leading-snug">{{ $materia?->nombre ?? 'Materia no disponible' }}</div>
                                                <div class="mt-1 text-[10px] font-medium leading-snug text-slate-700">{{ $nombreDocente }}</div>
                                            </button>
                                        @else
                                            <span class="text-slate-300 dark:text-neutral-600" aria-label="Sin clase">—</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                            @if($insertarReceso)
                                <tr>
                                    <td class="sticky left-0 z-10 border-b border-r border-slate-200 bg-slate-100 px-3 py-2 text-center font-black text-slate-700 dark:border-neutral-700 dark:bg-neutral-800 dark:text-slate-200">10:00AM-10:30AM</td>
                                    <td colspan="{{ $columnasUnicas->count() }}" class="border-b border-slate-200 bg-[repeating-linear-gradient(45deg,#f8fafc,#f8fafc_8px,#e2e8f0_8px,#e2e8f0_16px)] py-2 text-center text-xs font-black tracking-[.35em] text-slate-500">RECESO</td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-neutral-800 dark:bg-neutral-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h3 class="font-black text-slate-900 dark:text-white">Carga programada por docente</h3><p class="text-xs text-slate-500">Las horas corresponden a los bloques visibles. Pulsa el punto de color para resaltar las clases del docente. Su PDF individual conserva todos los bloques del docente dentro de los filtros académicos.</p></div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700 dark:bg-neutral-800 dark:text-slate-200">Total programado: {{ $totalHoras }} h</span>
            </div>
            <div class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                @foreach($horasPorDocente as $docente)
                    <div wire:key="horario-general-docente-{{ $docente['id'] ?? 'sin' }}" class="flex min-w-0 items-center gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-sky-300 hover:shadow-sm dark:border-neutral-800 dark:hover:border-sky-900">
                        @if($docente['id'])
                            <button type="button" data-docente="{{ $docente['id'] }}" x-on:click="resaltarDocente($el.dataset.docente)" :aria-pressed="docenteActivo === $el.dataset.docente" :class="docenteActivo === $el.dataset.docente ? 'ring-2 ring-sky-600 ring-offset-2' : ''" class="h-4 w-4 shrink-0 rounded-full border border-black/10" style="background:{{ $docente['color'] }}" title="Resaltar clases de {{ $docente['nombre'] }}" aria-label="Resaltar clases de {{ $docente['nombre'] }}"></button>
                        @else
                            <span class="h-3 w-3 shrink-0 rounded-full" style="background:{{ $docente['color'] }}"></span>
                        @endif

                        <div class="min-w-0 flex-1">
                            <div class="break-words text-xs font-bold text-slate-700 dark:text-slate-200">{{ $docente['nombre'] }}</div>
                            <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[10px] font-semibold text-slate-500">
                                <span>{{ $docente['materias'] }} {{ $docente['materias'] === 1 ? 'materia' : 'materias' }}</span>
                                <span aria-hidden="true">·</span>
                                <span class="font-black text-[#006492] dark:text-sky-300">{{ $docente['horas'] }} h</span>
                            </div>
                        </div>

                        @if($docente['url'])
                            <button
                                type="button"
                                data-url="{{ $docente['url'] }}"
                                data-titulo="Horario docente · {{ $docente['nombre'] }}"
                                x-on:click.prevent="abrirPdf($el.dataset.url, $el.dataset.titulo)"
                                class="shrink-0 cursor-pointer rounded-lg bg-[#006492] px-2.5 py-1.5 text-[10px] font-black text-white transition hover:bg-[#075a81] focus:outline-none focus:ring-2 focus:ring-sky-300"
                            >Ver horario</button>
                        @else
                            <span class="shrink-0 rounded-lg bg-slate-100 px-2 py-1 text-[10px] font-bold text-slate-400 dark:bg-neutral-800">Sin docente</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif
    </div>
    </div>

    <template x-teleport="body">
        <div x-ref="detalleClase" x-show="tooltip !== null" x-cloak role="tooltip" class="pointer-events-none fixed z-[150] w-[320px] max-w-[calc(100vw_-_16px)] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl dark:border-neutral-700 dark:bg-neutral-900" :style="{left: tooltipX+'px', top: tooltipY+'px'}">
            <div class="h-1" :style="{background: tooltip?.color || '#006492'}"></div>
            <div class="space-y-2 p-3 text-xs text-slate-600 dark:text-slate-300">
                <div class="text-[10px] font-bold uppercase tracking-wider text-[#006492] dark:text-sky-300">Detalle de clase · <span x-text="tooltip?.clave"></span></div>
                <div class="text-sm font-bold text-slate-900 dark:text-white" x-text="tooltip?.materia"></div>
                <div><b>Docente:</b> <span x-text="tooltip?.profesor"></span></div>
                <div><b>Grupo:</b> <span x-text="tooltip?.grupo"></span></div>
                <div><b>Generación:</b> <span x-text="tooltip?.generacion"></span></div>
                <div class="flex items-center justify-between gap-2 border-t border-slate-200 pt-2 dark:border-neutral-700"><span x-text="tooltip?.hora"></span><b x-text="tooltip?.duracion"></b></div>
            </div>
        </div>
    </template>

    <div
        x-show="pdf"
        x-cloak
        x-transition.opacity
        class="fixed inset-0 z-[120] grid place-items-center bg-black/45 p-4 backdrop-blur-sm"
        x-on:click.self="cerrarPdf()"
        x-on:keydown.escape.window="if (pdf) cerrarPdf()"
        role="dialog"
        aria-modal="true"
    >
        <div class="w-full max-w-[1500px] overflow-hidden rounded-2xl bg-white shadow-2xl dark:bg-neutral-900">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 dark:border-neutral-800">
                <div class="min-w-0">
                    <h3 class="font-black text-slate-900 dark:text-white" x-text="'Vista previa · ' + pdfTitulo"></h3>
                    <p class="text-xs text-slate-500">{{ $ciclo_escolar }} · {{ $periodo_escolar }}</p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <a
                        x-bind:href="pdfUrl"
                        target="_blank"
                        rel="noopener"
                        class="cursor-pointer rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-[#006492] transition hover:bg-sky-50 dark:border-neutral-700 dark:text-sky-300 dark:hover:bg-neutral-800"
                    >Abrir en pestaña</a>
                    <button
                        type="button"
                        x-on:click="cerrarPdf()"
                        class="grid h-9 w-9 cursor-pointer place-items-center rounded-lg border border-slate-200 text-slate-600 dark:border-neutral-700 dark:text-slate-300"
                        aria-label="Cerrar vista previa"
                    >×</button>
                </div>
            </div>

            <div class="relative h-[82vh] bg-slate-100 dark:bg-neutral-950">
                <div
                    x-show="!pdfLoaded"
                    class="absolute inset-0 z-10 grid place-items-center bg-white/90 dark:bg-neutral-900/90"
                >
                    <div class="text-center">
                        <svg class="mx-auto h-8 w-8 animate-spin text-[#006492]" viewBox="0 0 24 24" fill="none">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                        </svg>
                        <p class="mt-2 text-xs font-semibold text-slate-500">Generando vista previa del PDF…</p>
                    </div>
                </div>

                {{-- IMPORTANTE: el iframe solo existe cuando el modal está abierto.
                     Evita src="" (que recarga la página actual dentro del iframe y puede provocar carga recursiva). --}}
                <template x-if="pdf">
                    <iframe
                        x-bind:src="pdfUrl"
                        x-on:load="pdfLoaded = true"
                        class="h-full w-full border-0"
                        title="Vista previa del horario general semiescolarizado"
                    ></iframe>
                </template>
            </div>
        </div>
    </div>

    <div x-show="eliminar" x-cloak class="fixed inset-0 z-[130] grid place-items-center bg-black/50 p-4 backdrop-blur-sm" @click.self="eliminar=false">
        <div class="w-full max-w-3xl overflow-hidden rounded-2xl bg-white shadow-2xl dark:bg-neutral-900">
            <div class="border-b border-slate-200 p-5 dark:border-neutral-800">
                <h3 class="text-lg font-black text-rose-700">Eliminar horario por grupo</h3>
                <p class="mt-1 text-sm text-slate-500">Ya no se elimina toda la modalidad. Solo se borrarán los grupos que selecciones dentro de {{ $ciclo_escolar }} · {{ $periodo_escolar }}.</p>
            </div>
            <div class="max-h-[55vh] overflow-y-auto p-5">
                <div class="mb-3 flex justify-between gap-2">
                    <span class="text-xs font-bold text-slate-500">{{ count($grupos_eliminar) }} seleccionados</span>
                    <flux:button wire:click="seleccionarTodosGruposEliminar" variant="ghost" size="sm" class="cursor-pointer">Seleccionar todos</flux:button>
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach($gruposDisponibles as $grupo)
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 hover:border-rose-300 dark:border-neutral-800">
                            <input type="checkbox" wire:model.live="grupos_eliminar" value="{{ $grupo['clave_grupo'] }}" class="mt-1 rounded border-slate-300 text-rose-600 focus:ring-rose-600">
                            <span><b class="block text-sm text-slate-900 dark:text-white">{{ $grupo['licenciatura_corta'] }}</b><span class="text-xs text-slate-500">{{ $grupo['cuatrimestre'] }}° · Gen. {{ $grupo['generacion'] }} · {{ $grupo['registros'] }} registros</span></span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 p-4 dark:border-neutral-800">
                <flux:button variant="ghost" @click="eliminar=false" class="cursor-pointer">Cancelar</flux:button>
                <flux:button variant="danger" wire:click="eliminarGruposSeleccionados" class="cursor-pointer">Eliminar seleccionados</flux:button>
            </div>
        </div>
    </div>
</div>
