<?php

namespace App\Livewire\Admin\Documentacion;

use App\Models\Generacion;
use App\Models\Licenciatura;
use App\Services\Documentacion\PromediosService;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Promedios extends Component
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
        if (in_array($root, ['modo', 'licenciaturaIds', 'generacionIds', 'busqueda', 'soloSeleccionados'], true)
            || ($root === 'alumnoIds' && $this->soloSeleccionados)) {
            $this->resetPage('promediosPage');
        }
        if ($root === 'alumnoIds' && count($this->alumnoIds) > PromediosService::MAX_ALUMNOS) {
            $this->alumnoIds = array_slice($this->alumnoIds, 0, PromediosService::MAX_ALUMNOS);
            $this->addError('alumnoIds', 'El máximo es de 5,000 alumnos por selección.');
        }
    }

    public function limpiar(): void
    {
        $this->reset(['modo', 'licenciaturaIds', 'generacionIds', 'alumnoIds', 'busqueda', 'soloSeleccionados']);
        $this->resetValidation();
        $this->resetPage('promediosPage');
        $this->dispatch('promedios-limpiar');
    }

    public function limpiarAlumnos(): void
    {
        $this->alumnoIds = [];
        $this->soloSeleccionados = false;
        $this->resetValidation('alumnoIds');
        $this->resetPage('promediosPage');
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
        return app(PromediosService::class)->consulta($this->filtrosVista(),
            $this->modo === 'alumnos' && ! $this->soloSeleccionados ? $this->busqueda : '')
            ->paginate(15, ['*'], 'promediosPage');
    }

    public function seleccionarPagina(): void
    {
        if ($this->modo !== 'alumnos' || $this->soloSeleccionados) {
            return;
        }
        $ids = $this->ids(array_merge($this->alumnoIds, $this->pagina()->pluck('id')->all()));
        if (count($ids) > PromediosService::MAX_ALUMNOS) {
            $this->addError('alumnoIds', 'El máximo es de 5,000 alumnos por selección.');
            return;
        }
        $this->resetValidation('alumnoIds');
        $this->alumnoIds = $ids;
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
        $payload = match ($this->modo) {
            'alumnos' => ['modo' => 'alumnos', 'alumno_ids' => $seleccionados],
            'todos' => ['modo' => 'todos'],
            default => ['modo' => 'filtros', ...$filtros],
        };
        $puedeExportar = $this->modo === 'alumnos' ? count($seleccionados) > 0 : ($alumnos && $alumnos->total() > 0);

        return view('livewire.admin.documentacion.promedios', compact('licenciaturas', 'generaciones', 'alumnos', 'payload', 'puedeExportar', 'seleccionados'));
    }
}
