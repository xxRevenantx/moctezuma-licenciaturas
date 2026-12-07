<?php

namespace App\Livewire\Admin\Documentacion;

use App\Models\Generacion;
use App\Models\Licenciatura;
use App\Models\Modalidad;
use App\Services\ControlFoliosService;
use App\Services\CapturaFoliosService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ControlFolios extends Component
{
    use WithPagination;

    #[Url(except: 'faltantes')]
    public string $estado = 'faltantes';
    #[Url(except: '')]
    public string $licenciaturaId = '';
    #[Url(except: '')]
    public string $modalidadId = '';
    #[Url(except: '')]
    public string $generacionId = '';
    #[Url(except: 'excluir')]
    public string $bajas = 'excluir';
    public string $search = '';
    public array $seleccion = [];
    #[Locked]
    public array $captura = [];
    public array $nuevos = [];
    public array $eliminar = [];
    public string $mensaje = '';

    private function filtros(): array
    {
        return ['licenciatura_id' => $this->licenciaturaId, 'modalidad_id' => $this->modalidadId,
            'generacion_id' => $this->generacionId, 'search' => mb_substr($this->search, 0, 150),
            'bajas' => in_array($this->bajas, ['excluir', 'incluir', 'solo'], true) ? $this->bajas : 'excluir',
            'estado' => in_array($this->estado, ControlFoliosService::ESTADOS, true) ? $this->estado : 'faltantes'];
    }

    private function resultados(ControlFoliosService $service)
    {
        return $service->ordenar($service->filtrarEstado($service->consulta($service->calendario(), $this->filtros()), $this->filtros()['estado']));
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['estado', 'licenciaturaId', 'modalidadId', 'generacionId', 'search', 'bajas'], true)) {
            $this->seleccion = [];
            $this->resetErrorBag('seleccion');
            $this->resetPage('foliosPage');
        }
    }

    public function updatingPaginators(): void { $this->seleccion = []; }

    public function seleccionarEstado(string $estado): void
    {
        Gate::authorize('admin.administracion');
        $this->estado = in_array($estado, ControlFoliosService::ESTADOS, true) ? $estado : 'faltantes';
        $this->seleccion = [];
        $this->resetPage('foliosPage');
    }

    public function limpiar(): void
    {
        Gate::authorize('admin.administracion');
        $this->reset(['estado', 'licenciaturaId', 'modalidadId', 'generacionId', 'search', 'bajas', 'seleccion']);
        $this->resetPage('foliosPage');
    }

    public function actualizar(): void
    {
        Gate::authorize('admin.administracion');
        $this->seleccion = [];
        $this->resetPage('foliosPage');
        $this->dispatch('refreshHeader');
    }

    public function seleccionarPagina(): void
    {
        Gate::authorize('admin.administracion');
        $this->resetErrorBag('seleccion');
        $this->seleccion = $this->resultados(app(ControlFoliosService::class))->forPage($this->getPage('foliosPage'), 25)->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    public function seleccionarFiltrados(): void
    {
        Gate::authorize('admin.administracion');
        $ids = $this->resultados(app(ControlFoliosService::class))->limit(101)->pluck('id');
        if ($ids->count() > 100) {
            $this->addError('seleccion', 'Hay más de 100 resultados. Reduce los filtros o selecciona una página.');
            return;
        }
        $this->resetErrorBag('seleccion');
        $this->seleccion = $ids->map(fn ($id) => (string) $id)->all();
    }

    public function abrirCaptura(?int $id = null): void
    {
        Gate::authorize('admin.administracion');
        $this->resetValidation();
        $ids = $id === null ? $this->seleccion : [$id];
        $ids = array_values(array_unique(array_filter($ids, fn ($v) => is_scalar($v) && ctype_digit((string) $v) && (int) $v > 0)));
        if (!$ids || count($ids) > 100) { $this->addError('seleccion', 'Selecciona entre 1 y 100 alumnos.'); return; }
        $rows = $this->resultados(app(ControlFoliosService::class))->whereIn('id', $ids)->get();
        if ($rows->count() !== count($ids)) { $this->addError('seleccion', 'La selección cambió. Actualiza la tabla e inténtalo otra vez.'); return; }
        $this->reset(['captura', 'nuevos', 'eliminar', 'mensaje']);
        foreach ($rows as $row) {
            $this->captura[$row->id] = ['nombre' => trim($row->apellido_paterno.' '.$row->apellido_materno.' '.$row->nombre),
                'matricula' => $row->matricula, 'folio' => $row->folio, 'generacion' => $row->generacion,
                'situacion' => $row->situacion];
            $this->nuevos[$row->id] = $row->folio ?? '';
            $this->eliminar[$row->id] = false;
        }
    }

    public function cancelarCaptura(): void
    {
        Gate::authorize('admin.administracion');
        $this->reset(['captura', 'nuevos', 'eliminar']);
        $this->resetValidation();
    }

    public function guardarCaptura(): void
    {
        Gate::authorize('admin.administracion');
        $this->validate(['nuevos' => 'array|max:100', 'nuevos.*' => 'nullable|string|max:10', 'eliminar' => 'array|max:100', 'eliminar.*' => 'boolean']);
        $cambios = [];
        foreach ($this->captura as $id => $original) {
            $nuevo = $this->nuevos[$id] ?? '';
            if ($this->eliminar[$id] ?? false) {
                $cambios[$id] = ['anterior' => $original['folio'], 'nuevo' => null];
            } elseif (trim($nuevo) !== '' && $nuevo !== $original['folio']) {
                $cambios[$id] = ['anterior' => $original['folio'], 'nuevo' => $nuevo];
            }
        }
        $cantidad = app(CapturaFoliosService::class)->guardar($cambios);
        $this->cancelarCaptura();
        $this->seleccion = [];
        $this->mensaje = $cantidad ? "Se actualizaron {$cantidad} folio(s)." : 'No hubo cambios de folio.';
        $this->dispatch('refreshHeader');
    }

    public function render()
    {
        Gate::authorize('admin.administracion');
        $service = app(ControlFoliosService::class);
        $calendario = $service->calendario();
        $consulta = $service->consulta($calendario, $this->filtros());
        $resumen = $service->resumen($consulta);
        $alumnos = $service->ordenar($service->filtrarEstado($consulta, $this->filtros()['estado']))->paginate(25, ['*'], 'foliosPage');
        return view('livewire.admin.documentacion.control-folios', [
            'alumnos' => $alumnos, 'resumen' => $resumen, 'calendario' => $calendario, 'filtrosExportacion' => $this->filtros(),
            'licenciaturas' => Licenciatura::query()->orderBy('nombre')->get(['id', 'nombre']),
            'modalidades' => Modalidad::query()->orderBy('nombre')->get(['id', 'nombre']),
            'generaciones' => Generacion::query()->orderByDesc('generacion')->get(['id', 'generacion']),
        ]);
    }
}
