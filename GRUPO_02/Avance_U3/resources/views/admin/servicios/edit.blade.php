@extends('layouts.app')

@section('title', 'Editar servicio')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Editar servicio</h3>
        <p class="text-muted small mb-0">{{ $servicio->codigo_servicio }} · {{ $servicio->nombre }}</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        @if ($servicio->activo)
            <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Activo</span>
        @else
            <span class="badge bg-secondary"><i class="bi bi-slash-circle me-1"></i>Inactivo</span>
        @endif
        <a href="{{ route('admin.servicios.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Volver al catálogo
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        @include('admin.servicios._form')
    </div>
</div>
@endsection
