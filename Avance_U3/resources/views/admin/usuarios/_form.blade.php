@php($esEdicion = $usuario->exists)

<form method="POST" action="{{ $esEdicion ? route('admin.usuarios.update', $usuario) : route('admin.usuarios.store') }}">
    @csrf
    @if ($esEdicion)
        @method('PUT')
    @endif

    <div class="row g-3">
        <div class="col-md-6">
            <label for="nombre_completo" class="form-label fw-semibold">Nombre completo <span class="text-danger">*</span></label>
            <input type="text" name="nombre_completo" id="nombre_completo"
                   value="{{ old('nombre_completo', $usuario->nombre_completo) }}"
                   class="form-control @error('nombre_completo') is-invalid @enderror" maxlength="120" required>
            @error('nombre_completo')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-6">
            <label for="codigo_institucional" class="form-label fw-semibold">Código institucional <span class="text-danger">*</span></label>
            <input type="text" name="codigo_institucional" id="codigo_institucional"
                   value="{{ old('codigo_institucional', $usuario->codigo_institucional) }}"
                   class="form-control @error('codigo_institucional') is-invalid @enderror" maxlength="20" required>
            @error('codigo_institucional')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-6">
            <label for="email" class="form-label fw-semibold">Correo electrónico <span class="text-danger">*</span></label>
            <input type="email" name="email" id="email"
                   value="{{ old('email', $usuario->email) }}"
                   class="form-control @error('email') is-invalid @enderror" maxlength="120" required>
            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-6">
            <label for="id_rol" class="form-label fw-semibold">Rol <span class="text-danger">*</span></label>
            <select name="id_rol" id="id_rol" class="form-select @error('id_rol') is-invalid @enderror" required>
                <option value="">Seleccione un rol</option>
                @foreach ($roles as $rol)
                    <option value="{{ $rol->id_rol }}" @selected((int) old('id_rol', $usuario->id_rol) === (int) $rol->id_rol)>
                        {{ $rol->nombre }}
                    </option>
                @endforeach
            </select>
            @error('id_rol')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-6">
            <label for="dependencia_oficina" class="form-label fw-semibold">Dependencia / Oficina <span class="text-danger">*</span></label>
            <input type="text" name="dependencia_oficina" id="dependencia_oficina"
                   value="{{ old('dependencia_oficina', $usuario->dependencia_oficina) }}"
                   class="form-control @error('dependencia_oficina') is-invalid @enderror" maxlength="100" required>
            @error('dependencia_oficina')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-6">
            <label for="especialidad_ti" class="form-label fw-semibold">Especialidad TI <span class="text-muted fw-normal">(opcional)</span></label>
            <input type="text" name="especialidad_ti" id="especialidad_ti"
                   value="{{ old('especialidad_ti', $usuario->especialidad_ti) }}"
                   class="form-control @error('especialidad_ti') is-invalid @enderror" maxlength="100">
            @error('especialidad_ti')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-6">
            <label for="password" class="form-label fw-semibold">
                Contraseña {{ $esEdicion ? '(dejar vacío para conservar)' : '' }}
                @unless ($esEdicion)<span class="text-danger">*</span>@endunless
            </label>
            <input type="password" name="password" id="password"
                   class="form-control @error('password') is-invalid @enderror" minlength="8" maxlength="100"
                   autocomplete="new-password" @unless ($esEdicion) required @endunless>
            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-6">
            <label for="password_confirmation" class="form-label fw-semibold">Confirmar contraseña</label>
            <input type="password" name="password_confirmation" id="password_confirmation"
                   class="form-control" minlength="8" maxlength="100" autocomplete="new-password"
                   @unless ($esEdicion) required @endunless>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
        <a href="{{ route('admin.index') }}" class="btn btn-outline-secondary">Cancelar</a>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-save me-1"></i> {{ $esEdicion ? 'Guardar cambios' : 'Registrar usuario' }}
        </button>
    </div>
</form>
