@extends('layouts.app')

@section('title', 'Catálogo de servicios')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Catálogo de servicios</h3>
        <p class="text-muted small mb-0">Alta, edición y disponibilidad de los servicios de soporte TI.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="{{ route('admin.servicios.create') }}" class="btn btn-sm btn-primary">
            <i class="bi bi-plus-lg me-1"></i> Nuevo servicio
        </a>
        <span class="badge bg-danger fs-6"><i class="bi bi-shield-lock me-1"></i> Acceso exclusivo de Administración</span>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.servicios.index') }}" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label for="q" class="form-label small fw-semibold">Buscar</label>
                <input type="text" name="q" id="q" value="{{ $texto }}" maxlength="100"
                       class="form-control form-control-sm" placeholder="Código, nombre o descripción">
            </div>
            <div class="col-md-3">
                <label for="estado" class="form-label small fw-semibold">Estado</label>
                <select name="estado" id="estado" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <option value="activo" @selected($estado === 'activo')>Activos</option>
                    <option value="inactivo" @selected($estado === 'inactivo')>Inactivos</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search me-1"></i> Filtrar</button>
                <a href="{{ route('admin.servicios.index') }}" class="btn btn-sm btn-outline-secondary">Limpiar</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold"><i class="bi bi-hdd-stack text-primary me-1"></i> Servicios registrados</h6>
        <span class="badge bg-light text-dark border">{{ $servicios->total() }} servicios</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>Código</th>
                    <th>Nombre</th>
                    <th>Descripción</th>
                    <th class="text-center">Categorías</th>
                    <th class="text-center">Tickets</th>
                    <th class="text-center">Artículos</th>
                    <th>Estado</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($servicios as $servicio)
                    <tr>
                        <td class="fw-semibold small"><span class="badge bg-light text-dark border">{{ $servicio->codigo_servicio }}</span></td>
                        <td class="fw-semibold small">{{ $servicio->nombre }}</td>
                        <td class="small text-muted">{{ \Illuminate\Support\Str::limit($servicio->descripcion, 90) }}</td>
                        <td class="text-center small">{{ $servicio->categorias_count }}</td>
                        <td class="text-center small">{{ $servicio->tickets_count }}</td>
                        <td class="text-center small">{{ $servicio->articulos_count }}</td>
                        <td>
                            @if ($servicio->activo)
                                <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Activo</span>
                            @else
                                <span class="badge bg-secondary"><i class="bi bi-slash-circle me-1"></i>Inactivo</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                <a href="{{ route('admin.servicios.edit', $servicio) }}"
                                   class="btn btn-sm btn-outline-primary" title="Editar servicio">
                                    <i class="bi bi-pencil-square"></i>
                                </a>
                                <form method="POST" action="{{ route('admin.servicios.toggle', $servicio) }}"
                                      data-confirm="{{ $servicio->activo ? '¿Desactivar el servicio ' . $servicio->nombre . '? No se podrá seleccionar en nuevos tickets.' : '¿Reactivar el servicio ' . $servicio->nombre . '?' }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-sm btn-outline-{{ $servicio->activo ? 'danger' : 'success' }}"
                                            title="{{ $servicio->activo ? 'Desactivar servicio' : 'Activar servicio' }}">
                                        <i class="bi bi-{{ $servicio->activo ? 'toggle-on' : 'toggle-off' }}"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">
                            <i class="bi bi-inbox fs-4 d-block mb-1"></i>
                            No hay servicios que coincidan con los filtros.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($servicios->hasPages())
        <div class="card-footer bg-white">
            {{ $servicios->links() }}
        </div>
    @endif
</div>
@endsection
