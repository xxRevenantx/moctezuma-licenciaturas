<?php

namespace App\Livewire\Admin\Documentacion;

use App\Exports\SabanaExport;
use App\Models\Generacion;
use App\Models\Licenciatura;
use App\Services\Documentacion\SabanasService;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class Sabanas extends Component
{
    use WithPagination;

    public string $modo = 'filtros';
    public array $licenciaturaIds = [];
    public array $generacionIds = [];
    public array $alumnoIds = [];
    public string $busqueda = '';
    public bool $soloSeleccionados = false;

    public function boot(): void
    {
        Gate::authorize('admin.administracion');
    }

    public function updated(string $property): void
    {
        $root = explode('.', $property)[0];
        $this->resetValidation('exportacion');
        if (in_array($root, ['modo', 'licenciaturaIds', 'generacionIds', 'busqueda', 'soloSeleccionados'], true)
            || ($root === 'alumnoIds' && $this->soloSeleccionados)) {
            $this->resetPage('sabanasPage');
        }
        if ($root === 'alumnoIds' && count($this->alumnoIds) > SabanasService::MAX_ALUMNOS) {
            $this->alumnoIds = array_slice($this->alumnoIds, 0, SabanasService::MAX_ALUMNOS);
            $this->addError('alumnoIds', 'El máximo es de 5,000 alumnos por selección.');
        }
    }

    public function limpiar(): void
    {
        $this->reset(['modo', 'licenciaturaIds', 'generacionIds', 'alumnoIds', 'busqueda', 'soloSeleccionados']);
        $this->resetValidation();
        $this->resetPage('sabanasPage');
        $this->dispatch('sabanas-limpiar');
    }

    public function limpiarAlumnos(): void
    {
        $this->alumnoIds = [];
        $this->soloSeleccionados = false;
        $this->resetValidation(['alumnoIds', 'exportacion']);
        $this->resetPage('sabanasPage');
    }

    private function ids(array $ids): array
    {
        return array_values(array_unique(array_map('strval', array_filter($ids,
            fn ($id) => is_scalar($id) && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false))));
    }

    private function filtrosVista(): array
    {
        if ($this->modo === 'todos') {
            return [];
        }
        if ($this->modo === 'alumnos' && $this->soloSeleccionados) {
            return ['alumno_ids' => $this->ids($this->alumnoIds)];
        }

        return ['licenciatura_ids' => $this->ids($this->licenciaturaIds), 'generacion_ids' => $this->ids($this->generacionIds)];
    }

    private function pagina()
    {
        return app(SabanasService::class)->consulta($this->filtrosVista(),
            $this->modo === 'alumnos' && ! $this->soloSeleccionados ? $this->busqueda : '')
            ->paginate(15, ['*'], 'sabanasPage');
    }

    public function seleccionarPagina(): void
    {
        if ($this->modo !== 'alumnos' || $this->soloSeleccionados) {
            return;
        }
        $ids = $this->ids(array_merge($this->alumnoIds, $this->pagina()->pluck('id')->all()));
        if (count($ids) > SabanasService::MAX_ALUMNOS) {
            $this->addError('alumnoIds', 'El máximo es de 5,000 alumnos por selección.');
            return;
        }
        $this->resetValidation(['alumnoIds', 'exportacion']);
        $this->alumnoIds = $ids;
    }

    private function payload(): array
    {
        return match ($this->modo) {
            'alumnos' => ['modo' => 'alumnos', 'alumno_ids' => $this->ids($this->alumnoIds)],
            'todos' => ['modo' => 'todos'],
            default => ['modo' => $this->modo, ...$this->filtrosVista()],
        };
    }

    public function seleccionarResultados(): void
    {
        if ($this->modo !== 'alumnos' || $this->soloSeleccionados) {
            return;
        }
        $nuevos = app(SabanasService::class)->elegibles($this->filtrosVista(), $this->busqueda)
            ->orderBy('inscripciones.id')->limit(SabanasService::MAX_ALUMNOS + 1)->pluck('inscripciones.id')->all();
        $ids = $this->ids(array_merge($this->alumnoIds, $nuevos));
        if (count($ids) > SabanasService::MAX_ALUMNOS) {
            $this->addError('alumnoIds', 'Hay más de 5,000 alumnos. Reduce los filtros o usa el reporte por grupos.');
            return;
        }
        $this->resetValidation(['alumnoIds', 'exportacion']);
        $this->alumnoIds = $ids;
    }

    public function exportarSabanas()
    {
        Gate::authorize('admin.administracion');
        $this->resetValidation('exportacion');
        // No se aplican búsqueda ni paginación a la exportación personalizada.
        $rows = app(SabanasService::class)->reporte($this->payload());
        $alcance = match ($this->modo) {
            'alumnos' => 'ALUMNOS', 'todos' => 'GENERAL', default => 'GRUPOS',
        };
        return Excel::download(new SabanaExport($rows), 'SABANA_CERTIFICADOS_'.$alcance.'_'.now()->format('Ymd_His').'.xlsx');
    }

    public function render()
    {
        $licenciaturas = Licenciatura::query()->orderBy('nombre')->get(['id', 'nombre']);
        $generaciones = Generacion::query()->orderByDesc('generacion')->get(['id', 'generacion']);
        $filtros = $this->filtrosVista();
        $seleccionados = $this->ids($this->alumnoIds);
        $mostrar = in_array($this->modo, ['todos', 'alumnos'], true)
            || ($this->modo === 'filtros' && (! empty($filtros['licenciatura_ids']) || ! empty($filtros['generacion_ids'])));
        $alumnos = $mostrar ? $this->pagina() : null;
        $puedeExportar = $this->modo === 'alumnos' ? count($seleccionados) > 0 : ($alumnos && $alumnos->total() > 0);

        return view('livewire.admin.documentacion.sabanas', compact('licenciaturas', 'generaciones', 'alumnos', 'puedeExportar', 'seleccionados'));
    }
}
