@extends('layouts.app')

@section('title', 'Auditoría del sistema')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Auditoría del sistema</h3>
        <p class="text-muted small mb-0">Consulta de acciones críticas registradas en la plataforma.</p>
    </div>
    <span class="badge bg-danger fs-6"><i class="bi bi-shield-lock me-1"></i> Acceso exclusivo de Administración</span>
</div>

<div class="card mb-4">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold"><i class="bi bi-funnel text-primary me-1"></i> Filtros</h6>
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route('admin.auditoria.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="q" class="form-label small fw-semibold">Buscar</label>
                <input type="text" name="q" id="q" value="{{ $texto }}" maxlength="100"
                       class="form-control form-control-sm" placeholder="Descripción, usuario, acción o IP">
            </div>
            <div class="col-md-2">
                <label for="modulo" class="form-label small fw-semibold">Módulo</label>
                <select name="modulo" id="modulo" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    @foreach ($modulos as $opcion)
                        <option value="{{ $opcion }}" @selected($modulo === $opcion)>{{ $opcion }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="accion" class="form-label small fw-semibold">Acción</label>
                <select name="accion" id="accion" class="form-select form-select-sm">
                    <option value="">Todas</option>
                    @foreach ($acciones as $opcion)
                        <option value="{{ $opcion }}" @selected($accion === $opcion)>{{ $opcion }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="id_usuario" class="form-label small fw-semibold">Usuario</label>
                <select name="id_usuario" id="id_usuario" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    @foreach ($usuarios as $usuarioOpcion)
                        <option value="{{ $usuarioOpcion->id_usuario }}" @selected($idUsuario === (int) $usuarioOpcion->id_usuario)>
                            {{ $usuarioOpcion->nombre_completo }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="desde" class="form-label small fw-semibold">Desde</label>
                <input type="date" name="desde" id="desde" value="{{ $desde }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label for="hasta" class="form-label small fw-semibold">Hasta</label>
                <input type="date" name="hasta" id="hasta" value="{{ $hasta }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="bi bi-search me-1"></i> Filtrar
                </button>
                <a href="{{ route('admin.auditoria.index') }}" class="btn btn-sm btn-outline-secondary">
                    Limpiar filtros
                </a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold"><i class="bi bi-clipboard-data text-primary me-1"></i> Eventos registrados</h6>
        <span class="badge bg-light text-dark border">{{ $auditorias->total() }} eventos</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>Fecha</th>
                    <th>Usuario</th>
                    <th>Módulo</th>
                    <th>Acción</th>
                    <th>Descripción</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($auditorias as $auditoria)
                    <tr>
                        <td class="small text-nowrap">{{ $auditoria->fecha_evento?->format('d/m/Y H:i:s') }}</td>
                        <td class="small">
                            @if ($auditoria->usuario)
                                <div class="fw-semibold">{{ $auditoria->usuario->nombre_completo }}</div>
                                <div class="text-muted" style="font-size: 0.72rem;">{{ $auditoria->usuario->email }}</div>
                            @else
                                <span class="text-muted">Usuario no disponible</span>
                            @endif
                        </td>
                        <td class="small"><span class="badge bg-light text-dark border">{{ $auditoria->modulo }}</span></td>
                        <td class="small"><span class="badge bg-secondary">{{ $auditoria->accion }}</span></td>
                        <td class="small">{{ $auditoria->descripcion_evento }}</td>
                        <td class="small text-muted">{{ $auditoria->ip_origen }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">
                            <i class="bi bi-inbox fs-4 d-block mb-1"></i>
                            No hay eventos de auditoría que coincidan con los filtros.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($auditorias->hasPages())
        <div class="card-footer bg-white">
            {{ $auditorias->links() }}
        </div>
    @endif
</div>
@endsection
