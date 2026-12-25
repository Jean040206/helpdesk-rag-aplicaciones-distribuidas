@php($esEdicion = $servicio->exists)

<form method="POST" action="{{ $esEdicion ? route('admin.servicios.update', $servicio) : route('admin.servicios.store') }}">
    @csrf
    @if ($esEdicion)
        @method('PUT')
    @endif

    <div class="row g-3">
        <div class="col-md-4">
            <label for="codigo_servicio" class="form-label fw-semibold">Código <span class="text-danger">*</span></label>
            <input type="text" name="codigo_servicio" id="codigo_servicio"
                   value="{{ old('codigo_servicio', $servicio->codigo_servicio) }}"
                   class="form-control text-uppercase @error('codigo_servicio') is-invalid @enderror"
                   maxlength="20" placeholder="SRV-EJEMPLO" required>
            <div class="form-text">Letras mayúsculas, números y guiones (máx. 20).</div>
            @error('codigo_servicio')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-8">
            <label for="nombre" class="form-label fw-semibold">Nombre <span class="text-danger">*</span></label>
            <input type="text" name="nombre" id="nombre"
                   value="{{ old('nombre', $servicio->nombre) }}"
                   class="form-control @error('nombre') is-invalid @enderror" maxlength="100" required>
            @error('nombre')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12">
            <label for="descripcion" class="form-label fw-semibold">Descripción <span class="text-danger">*</span></label>
            <textarea name="descripcion" id="descripcion" rows="3" maxlength="255"
                      class="form-control @error('descripcion') is-invalid @enderror" required>{{ old('descripcion', $servicio->descripcion) }}</textarea>
            @error('descripcion')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12">
            <div class="form-check form-switch">
                <input type="hidden" name="activo" value="0">
                <input class="form-check-input" type="checkbox" role="switch" name="activo" id="activo" value="1"
                       @checked(old('activo', $servicio->activo ?? true))>
                <label class="form-check-label fw-semibold" for="activo">Servicio activo</label>
            </div>
            <div class="form-text">Los servicios inactivos no aparecen al registrar nuevos tickets.</div>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
        <a href="{{ route('admin.servicios.index') }}" class="btn btn-outline-secondary">Cancelar</a>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-save me-1"></i> {{ $esEdicion ? 'Guardar cambios' : 'Registrar servicio' }}
        </button>
    </div>
</form>
