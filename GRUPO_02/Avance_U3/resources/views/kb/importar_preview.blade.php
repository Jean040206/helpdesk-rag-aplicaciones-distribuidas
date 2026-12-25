@extends('layouts.app')

@section('title', 'Vista previa de importación')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Vista previa de importación</h3>
        <p class="text-muted small mb-0">
            Revise el texto extraído y ajuste los metadatos antes de crear los artículos de conocimiento.
        </p>
    </div>
    <a href="{{ route('kb.importar') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Cargar otro documento
    </a>
</div>

<div class="alert alert-info d-flex flex-wrap align-items-start gap-2" role="alert">
    <i class="bi bi-file-earmark-text fs-5"></i>
    <div class="small">
        <strong>{{ $meta['archivo_original'] }}</strong>
        <span class="text-muted">
            &middot; {{ strtoupper($meta['archivo_extension']) }}
            &middot; {{ number_format($meta['archivo_tamano'] / 1024, 1) }} KB
            &middot; SHA-256: <code>{{ substr($meta['archivo_hash'], 0, 16) }}…</code>
        </span>
        <div class="mt-1">
            Se creará(n) <strong>{{ count($fragmentos) }}</strong> artículo(s) de conocimiento a partir de este documento.
        </div>
    </div>
</div>

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>
        Revise los campos marcados antes de confirmar la importación.
    </div>
@endif

<form method="POST" action="{{ route('kb.importar.confirm') }}" id="form-confirmar-importacion">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-collection text-primary me-1"></i> Fragmentos extraídos</h6>
                </div>
                <div class="card-body">
                    @foreach ($fragmentos as $indice => $fragmento)
                        <fieldset class="border rounded p-3 mb-3 bg-light bg-opacity-50">
                            <legend class="float-none w-auto px-2 fs-6 fw-bold mb-0">Fragmento {{ $indice + 1 }}</legend>

                            <div class="mb-2">
                                <label for="fragmento_titulo_{{ $indice }}" class="form-label fw-semibold small">Título</label>
                                <input type="text"
                                       name="fragmentos[{{ $indice }}][titulo]"
                                       id="fragmento_titulo_{{ $indice }}"
                                       value="{{ old("fragmentos.$indice.titulo", $fragmento['titulo']) }}"
                                       class="form-control form-control-sm @error("fragmentos.$indice.titulo") is-invalid @enderror"
                                       maxlength="180" required>
                                @error("fragmentos.$indice.titulo")
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-0">
                                <label for="fragmento_contenido_{{ $indice }}" class="form-label fw-semibold small">
                                    Contenido
                                    <span class="text-muted fw-normal">({{ mb_strlen($fragmento['contenido']) }} caracteres)</span>
                                </label>
                                <textarea name="fragmentos[{{ $indice }}][contenido]"
                                          id="fragmento_contenido_{{ $indice }}"
                                          rows="{{ min(12, max(4, substr_count($fragmento['contenido'], "\n") + 4)) }}"
                                          class="form-control form-control-sm @error("fragmentos.$indice.contenido") is-invalid @enderror"
                                          maxlength="9000" required>{{ old("fragmentos.$indice.contenido", $fragmento['contenido']) }}</textarea>
                                @error("fragmentos.$indice.contenido")
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </div>

            <div class="card">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-clipboard2-pulse text-primary me-1"></i> Síntomas o problema y palabras clave</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="sintomas_problema" class="form-label fw-semibold small">Síntomas o problema <span class="text-danger">*</span></label>
                        <textarea name="sintomas_problema" id="sintomas_problema" rows="4"
                                  class="form-control @error('sintomas_problema') is-invalid @enderror"
                                  maxlength="5000" required>{{ old('sintomas_problema', $sintomas) }}</textarea>
                        <div class="form-text">Se asigna a todos los fragmentos para contextualizar la búsqueda. Mínimo 20 caracteres.</div>
                        @error('sintomas_problema')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-0">
                        <label for="palabras_clave" class="form-label fw-semibold small">Palabras clave <span class="text-danger">*</span></label>
                        <input type="text" name="palabras_clave" id="palabras_clave"
                               value="{{ old('palabras_clave', $palabrasClave) }}"
                               class="form-control @error('palabras_clave') is-invalid @enderror"
                               maxlength="200" required>
                        <div class="form-text">Separe los términos con espacios. Se usan para la búsqueda FULLTEXT y el asistente RAG.</div>
                        @error('palabras_clave')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-tags text-primary me-1"></i> Clasificación</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="id_servicio" class="form-label fw-semibold small">Servicio <span class="text-danger">*</span></label>
                        <select name="id_servicio" id="id_servicio"
                                class="form-select @error('id_servicio') is-invalid @enderror" required>
                            <option value="">Seleccione un servicio</option>
                            @foreach ($servicios as $servicio)
                                <option value="{{ $servicio->id_servicio }}"
                                    @selected((string) old('id_servicio', $meta['id_servicio']) === (string) $servicio->id_servicio)>
                                    {{ $servicio->nombre }}
                                </option>
                            @endforeach
                        </select>
                        @error('id_servicio')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="id_categoria" class="form-label fw-semibold small">Categoría <span class="text-danger">*</span></label>
                        <select name="id_categoria" id="id_categoria"
                                class="form-select @error('id_categoria') is-invalid @enderror" required>
                            <option value="">Seleccione un servicio primero</option>
                            @foreach ($categorias as $categoria)
                                <option value="{{ $categoria->id_categoria }}" data-service="{{ $categoria->id_servicio_default }}"
                                    @selected((string) old('id_categoria', $meta['id_categoria']) === (string) $categoria->id_categoria)>
                                    {{ $categoria->nombre }}
                                </option>
                            @endforeach
                        </select>
                        @error('id_categoria')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="tipo_documento" class="form-label fw-semibold small">Tipo de documento <span class="text-danger">*</span></label>
                        <select name="tipo_documento" id="tipo_documento"
                                class="form-select @error('tipo_documento') is-invalid @enderror" required>
                            <option value="">Seleccione el tipo</option>
                            @foreach ($tiposDocumento as $valor => $etiqueta)
                                <option value="{{ $valor }}"
                                    @selected(old('tipo_documento', $meta['tipo_documento']) === $valor)>
                                    {{ $etiqueta }}
                                </option>
                            @endforeach
                        </select>
                        @error('tipo_documento')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-0">
                        <label class="form-label fw-semibold small">Archivo original</label>
                        <div class="form-control bg-light small text-break">{{ $meta['archivo_original'] }}</div>
                        <div class="form-text">Se guardará en almacenamiento privado y podrá descargarse desde cada artículo.</div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-check2-circle me-1"></i> Confirmar importación
                    </button>
                    <a href="{{ route('kb.importar') }}" class="btn btn-outline-secondary w-100 mt-2">
                        Cancelar y descartar
                    </a>
                </div>
            </div>
        </div>
    </div>
</form>

<script src="{{ asset('assets/js/kb-importar.js') }}"></script>
@endsection
