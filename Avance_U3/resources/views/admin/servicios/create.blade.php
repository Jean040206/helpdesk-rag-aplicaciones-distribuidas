@extends('layouts.app')

@section('title', 'Nuevo servicio')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Nuevo servicio</h3>
        <p class="text-muted small mb-0">Registro de un servicio en el catálogo de soporte TI.</p>
    </div>
    <a href="{{ route('admin.servicios.index') }}" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Volver al catálogo
    </a>
</div>

<div class="card">
    <div class="card-body">
        @include('admin.servicios._form')
    </div>
</div>
@endsection
