@extends('layouts.app')

@section('title', 'Nuevo usuario')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Nuevo usuario</h3>
        <p class="text-muted small mb-0">Registro de una cuenta institucional y asignación de rol.</p>
    </div>
    <a href="{{ route('admin.index') }}" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Volver al listado
    </a>
</div>

<div class="card">
    <div class="card-body">
        @include('admin.usuarios._form')
    </div>
</div>
@endsection
