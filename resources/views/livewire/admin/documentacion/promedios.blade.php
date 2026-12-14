<div class="space-y-4" wire:key="promedios-pro">
    <section class="overflow-hidden rounded-2xl border border-neutral-200 bg-white shadow-sm dark:border-neutral-700 dark:bg-neutral-900">
        <div class="border-b border-neutral-200 bg-neutral-50 px-5 py-5 dark:border-neutral-700 dark:bg-neutral-800/60">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-teal-500/10 text-teal-700 dark:text-teal-300">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19h16M6 15V9m6 6V5m6 10v-3"/></svg>
                    </span>
                    <div>
                        <h2 class="text-xl font-bold text-neutral-900 dark:text-neutral-100">Promedios académicos PRO</h2>
                        <p class="mt-1 text-sm text-neutral-600 dark:text-neutral-300">Configura el alcance, revisa los resultados y genera reportes institucionales.</p>
                    </div>
                </div>
                <button type="button" wire:click="limpiar" wire:loading.attr="disabled" class="rounded-lg border border-neutral-300 px-3 py-2 text-sm font-medium text-neutral-700 hover:bg-neutral-100 disabled:opacity-50 dark:border-neutral-600 dark:text-neutral-200 dark:hover:bg-neutral-700">Limpiar selección</button>
            </div>
        </div>

        <div class="space-y-5 p-4 sm:p-5">
            <fieldset>
                <legend class="mb-3 text-sm font-semibold text-neutral-800 dark:text-neutral-100">1. Alcance del reporte</legend>
                <div class="grid gap-3 md:grid-cols-3">
                    @foreach ([
                        'filtros' => ['Por grupos', 'Una o varias licenciaturas y generaciones.'],
                        'alumnos' => ['Por alumnos', 'Selección individual o múltiple, de diferentes grupos.'],
                        'todos' => ['General institucional', 'Todas las inscripciones activas.'],
                    ] as $valor => $opcion)
                        <label wire:key="promedio-modo-{{ $valor }}" class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition {{ $modo === $valor ? 'border-teal-600 bg-teal-50 dark:border-teal-500 dark:bg-teal-950/40' : 'border-neutral-200 hover:border-teal-400 dark:border-neutral-700' }}">
                            <input type="radio" wire:model.live="modo" value="{{ $valor }}" class="mt-1 accent-teal-600">
                            <span><span class="block text-sm font-semibold text-neutral-900 dark:text-neutral-100">{{ $opcion[0] }}</span><span class="mt-1 block text-xs leading-relaxed text-neutral-600 dark:text-neutral-300">{{ $opcion[1] }}</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            @if ($modo !== 'todos')
                <div wire:key="promedios-filtros" class="space-y-3">
                    <div>
                        <h3 class="text-sm font-semibold text-neutral-800 dark:text-neutral-100">2. {{ $modo === 'alumnos' ? 'Filtrar candidatos' : 'Seleccionar licenciaturas y generaciones' }}</h3>
                        <p class="mt-1 text-xs text-neutral-500 dark:text-neutral-400">Marca al menos una licenciatura o generación para el reporte por grupos. Una categoría sin marcar no restringe la otra; si marcas ambas, se cruzan los filtros.</p>
                    </div>
                    <div class="grid gap-3 lg:grid-cols-2">
                        <fieldset class="min-w-0 rounded-xl border border-neutral-200 p-3 dark:border-neutral-700" x-data="{ filtro: '' }" x-on:promedios-limpiar.window="filtro = ''">
                            <legend class="px-1 text-sm font-medium">Licenciaturas ({{ count($licenciaturaIds) }})</legend>
                            <input type="search" x-model="filtro" placeholder="Buscar licenciatura…" aria-label="Buscar licenciatura" class="mb-2 w-full rounded-lg border border-neutral-200 bg-transparent px-3 py-2 text-sm dark:border-neutral-700">
                            <div class="max-h-44 space-y-1 overflow-y-auto pr-1">
                                @forelse ($licenciaturas as $lic)
                                    <label wire:key="promedio-lic-{{ $lic->id }}" x-show="!filtro || $el.textContent.toLocaleLowerCase().includes(filtro.toLocaleLowerCase())" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-2 text-sm hover:bg-neutral-100 dark:hover:bg-neutral-800">
                                        <input type="checkbox" wire:model.live="licenciaturaIds" value="{{ $lic->id }}" class="accent-teal-600">
                                        <span>{{ $lic->nombre }}</span>
                                    </label>
                                @empty
                                    <p class="p-2 text-xs text-neutral-500">No hay licenciaturas registradas.</p>
                                @endforelse
                            </div>
                        </fieldset>
                        <fieldset class="min-w-0 rounded-xl border border-neutral-200 p-3 dark:border-neutral-700" x-data="{ filtro: '' }" x-on:promedios-limpiar.window="filtro = ''">
                            <legend class="px-1 text-sm font-medium">Generaciones ({{ count($generacionIds) }})</legend>
                            <input type="search" x-model="filtro" placeholder="Buscar generación…" aria-label="Buscar generación" class="mb-2 w-full rounded-lg border border-neutral-200 bg-transparent px-3 py-2 text-sm dark:border-neutral-700">
                            <div class="max-h-44 space-y-1 overflow-y-auto pr-1">
                                @forelse ($generaciones as $gen)
                                    <label wire:key="promedio-gen-{{ $gen->id }}" x-show="!filtro || $el.textContent.toLocaleLowerCase().includes(filtro.toLocaleLowerCase())" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-2 text-sm hover:bg-neutral-100 dark:hover:bg-neutral-800">
                                        <input type="checkbox" wire:model.live="generacionIds" value="{{ $gen->id }}" class="accent-teal-600">
                                        <span>{{ $gen->generacion }}</span>
                                    </label>
                                @empty
                                    <p class="p-2 text-xs text-neutral-500">No hay generaciones registradas.</p>
                                @endforelse
                            </div>
                        </fieldset>
                    </div>
                </div>
            @endif

            @if ($modo === 'alumnos')
                <div wire:key="promedios-candidatos" class="space-y-3 rounded-xl border border-teal-200 bg-teal-50/60 p-4 dark:border-teal-800 dark:bg-teal-950/20">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-semibold">3. Seleccionar alumnos</h3>
                            <p class="text-xs text-neutral-600 dark:text-neutral-300">Los alumnos marcados se conservan al cambiar de búsqueda, filtros o página.</p>
                        </div>
                        <span class="rounded-lg bg-teal-700 px-3 py-2 text-sm font-bold text-white">{{ count($seleccionados) }} seleccionados</span>
                    </div>
                    <input type="search" wire:model.live.debounce.350ms="busqueda" @disabled($soloSeleccionados) placeholder="Nombre, apellidos o matrícula…" aria-label="Buscar alumno" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm disabled:opacity-50 dark:border-neutral-700 dark:bg-neutral-900">
                    <div class="flex flex-wrap items-center gap-3 text-sm">
                        <label class="flex cursor-pointer items-center gap-2"><input type="checkbox" wire:model.live="soloSeleccionados" class="accent-teal-600"> Ver solo seleccionados</label>
                        <button type="button" wire:click="seleccionarPagina" wire:loading.attr="disabled" @disabled($soloSeleccionados || !$alumnos || $alumnos->isEmpty()) class="rounded-lg border border-teal-600 px-3 py-1.5 font-medium text-teal-800 disabled:opacity-40 dark:text-teal-200">Seleccionar esta página</button>
                        <button type="button" wire:click="limpiarAlumnos" wire:loading.attr="disabled" class="rounded-lg px-3 py-1.5 font-medium text-neutral-600 hover:underline dark:text-neutral-300">Quitar todos</button>
                    </div>
                    @error('alumnoIds') <p role="alert" class="text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-neutral-200 px-4 py-3 dark:border-neutral-700">
                    <div>
                        <h3 class="text-sm font-bold">{{ $modo === 'alumnos' ? 'Alumnos disponibles' : 'Vista previa del reporte' }}</h3>
                        <p class="text-xs text-neutral-500 dark:text-neutral-400">{{ $alumnos ? $alumnos->total().' registros encontrados' : 'Selecciona el alcance para consultar los promedios.' }}</p>
                    </div>
                    <div wire:loading.delay class="text-sm font-medium text-teal-700 dark:text-teal-300" role="status" aria-live="polite">
                        <span class="inline-flex items-center gap-2"><svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".2"/><path d="M12 3a9 9 0 0 1 9 9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>Actualizando promedios…</span>
                    </div>
                </div>
                @if ($alumnos)
                    <div wire:loading.class="opacity-50" wire:key="promedios-tabla-{{ $modo }}" class="overflow-x-auto transition-opacity">
                        <table class="w-full min-w-[740px] text-left text-sm">
                            <thead class="bg-neutral-100 text-xs font-semibold uppercase text-neutral-600 dark:bg-neutral-800 dark:text-neutral-300">
                                <tr>
                                    @if ($modo === 'alumnos') <th class="px-3 py-3"><span class="sr-only">Seleccionar</span></th> @endif
                                    <th class="px-3 py-3">Matrícula</th><th class="px-3 py-3">Alumno</th><th class="px-3 py-3">Licenciatura</th><th class="px-3 py-3">Generación</th><th class="px-3 py-3 text-center">Materias</th><th class="px-3 py-3 text-center">Promedio</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-neutral-100 dark:divide-neutral-800">
                                @forelse ($alumnos as $alumno)
                                    <tr wire:key="promedio-alumno-{{ $alumno->id }}" class="hover:bg-neutral-50 dark:hover:bg-neutral-800/50 {{ $modo === 'alumnos' && in_array((string) $alumno->id, $seleccionados, true) ? 'bg-teal-50/50 dark:bg-teal-950/30' : '' }}">
                                        @if ($modo === 'alumnos')
                                            <td class="px-3 py-3"><input type="checkbox" wire:model.live="alumnoIds" value="{{ $alumno->id }}" aria-label="Seleccionar {{ $alumno->nombre }} {{ $alumno->apellido_paterno }}" class="accent-teal-600"></td>
                                        @endif
                                        <td class="whitespace-nowrap px-3 py-3 text-xs text-neutral-600 dark:text-neutral-300">{{ $alumno->matricula ?: ($alumno->matricula_interna ? 'INT: '.$alumno->matricula_interna : 'N/A') }}</td>
                                        <td class="px-3 py-3 font-medium">{{ trim("{$alumno->apellido_paterno} {$alumno->apellido_materno} {$alumno->nombre}") }}</td>
                                        <td class="px-3 py-3 text-xs">{{ $alumno->licenciatura?->nombre ?? 'Sin asignar' }}</td>
                                        <td class="whitespace-nowrap px-3 py-3 text-xs">{{ $alumno->generacion?->generacion ?? 'Sin asignar' }}</td>
                                        <td class="px-3 py-3 text-center tabular-nums">{{ $alumno->total_materias ?? 0 }}</td>
                                        <td class="px-3 py-3 text-center">
                                            @if ($alumno->promedio_final !== null)
                                                <span class="inline-block rounded-md bg-teal-100 px-2.5 py-1 font-bold tabular-nums text-teal-800 dark:bg-teal-900 dark:text-teal-100">{{ number_format((float) $alumno->promedio_final, 1) }}</span>
                                            @else
                                                <span class="text-xs text-neutral-500">Sin promedio</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="{{ $modo === 'alumnos' ? 7 : 6 }}" class="px-4 py-10 text-center text-neutral-500">No se encontraron alumnos activos con esta selección.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($alumnos->hasPages())
                        <div class="border-t border-neutral-200 p-3 dark:border-neutral-700">{{ $alumnos->links(data: ['scrollTo' => false]) }}</div>
                    @endif
                @else
                    <div class="px-4 py-10 text-center text-sm text-neutral-500">Marca una licenciatura o generación, o elige otro alcance para comenzar.</div>
                @endif
            </div>

            <form method="POST" action="{{ route('admin.pdf.documentacion.promedios') }}" target="_blank" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-neutral-200 bg-neutral-50 p-4 dark:border-neutral-700 dark:bg-neutral-800/50">
                @csrf
                <input type="hidden" name="seleccion" wire:key="promedios-payload-{{ sha1(json_encode($payload)) }}" value="{{ json_encode($payload, JSON_THROW_ON_ERROR) }}">
                <div>
                    <p class="text-sm font-bold">{{ $modo === 'alumnos' ? count($seleccionados) : ($alumnos?->total() ?? 0) }} alumnos para exportar</p>
                    <p class="text-xs text-neutral-500 dark:text-neutral-400">Reporte completo, agrupado por licenciatura y generación. Solo inscripciones activas.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" wire:loading.attr="disabled" @disabled(!$puedeExportar) class="inline-flex items-center gap-2 rounded-xl bg-red-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50">Exportar PDF <span aria-hidden="true">↗</span></button>
                    <button type="submit" formaction="{{ route('admin.word.documentacion.promedios') }}" wire:loading.attr="disabled" @disabled(!$puedeExportar) class="rounded-xl bg-[#006492] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#00547b] disabled:cursor-not-allowed disabled:opacity-50">Exportar Word</button>
                </div>
            </form>
            <p class="text-xs text-neutral-500 dark:text-neutral-400">El cálculo conserva los registros numéricos de la licenciatura y generación del alumno, truncados a un decimal. Sin calificaciones no equivale a cero.</p>
        </div>
    </section>
</div>
