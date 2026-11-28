<div x-data="{ modalidad: 'semiescolarizada' }" class="min-w-0">
    <!-- Encabezado -->
    <div class="flex flex-col gap-1">
        <h1 class="text-2xl md:text-3xl font-bold tracking-tight text-neutral-900 dark:text-white">
            Horarios generales
        </h1>
        <p class="text-sm text-neutral-500 dark:text-neutral-400 mb-5">
            Centro de programación académica · Consulta por modalidad, grupos y docentes.
        </p>
    </div>

    @if (\Illuminate\Support\Facades\Route::has('admin.plantilla-docente.index'))
    <a href="{{ route('admin.plantilla-docente.index') }}"
       class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-sky-200 bg-gradient-to-r from-sky-50 to-lime-50 p-4 shadow-sm transition hover:shadow-md dark:border-neutral-700 dark:from-sky-950/30 dark:to-neutral-900">
        <span>
            <strong class="block text-base text-[#006492] dark:text-sky-300">Plantilla Docente por Licenciatura PRO</strong>
            <span class="text-xs text-slate-600 dark:text-slate-300">Profesores programados por ciclo y periodo · Filtros múltiples · PDF, Word y Excel</span>
        </span>
        <span class="rounded-lg bg-[#006492] px-4 py-2 text-xs font-extrabold text-white">Abrir reporte →</span>
    </a>
    @endif

    <div class="mb-5 flex flex-wrap gap-2 rounded-xl border border-slate-200 bg-slate-50 p-1.5 dark:border-neutral-700 dark:bg-neutral-900" role="group" aria-label="Modalidad de horarios">
        <button type="button" @click="modalidad='escolarizada'" :aria-pressed="modalidad==='escolarizada'" :class="modalidad==='escolarizada' ? 'bg-[#006492] text-white shadow-sm' : 'text-slate-600 dark:text-slate-300'" class="flex-1 rounded-lg px-4 py-3 text-sm font-bold">Escolarizada · Por grupo</button>
        <button type="button" @click="modalidad='semiescolarizada'" :aria-pressed="modalidad==='semiescolarizada'" :class="modalidad==='semiescolarizada' ? 'bg-[#006492] text-white shadow-sm' : 'text-slate-600 dark:text-slate-300'" class="flex-1 rounded-lg px-4 py-3 text-sm font-bold">Semiescolarizada · Horario general</button>
    </div>
    <div x-show="modalidad==='escolarizada'" x-cloak class="min-w-0">
        <livewire:admin.horario-general.horario-general-escolarizada />
    </div>
    <div x-show="modalidad==='semiescolarizada'" x-cloak class="min-w-0">
        <livewire:admin.horario-general.horario-general-semiescolarizada />
    </div>
</div>
