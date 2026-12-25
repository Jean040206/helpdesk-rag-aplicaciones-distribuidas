@extends('layouts.app')

@section('title', 'Importar manual PDF/MD')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Importar manual (PDF o Markdown)</h3>
        <p class="text-muted small mb-0">
            El texto se extrae al importar y se divide en secciones para que la búsqueda y el asistente RAG lo recuperen.
        </p>
    </div>
    <a href="{{ route('kb.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Volver a la base
    </a>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold"><i class="bi bi-file-earmark-arrow-up text-primary me-1"></i> Documento a importar</h6>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('kb.importar.preview') }}" enctype="multipart/form-data" id="form-importar-manual">
                    @csrf

                    <div class="mb-3">
                        <label for="archivo" class="form-label fw-semibold small">Archivo PDF o Markdown (.md) <span class="text-danger">*</span></label>
                        <input type="file" name="archivo" id="archivo" accept=".pdf,.md,application/pdf,text/markdown,text/plain"
                               class="form-control @error('archivo') is-invalid @enderror" required>
                        <div class="form-text">
                            Tamaño máximo 5 MB. Los PDF deben tener texto seleccionable (los PDF escaneados requieren OCR y no se admiten).
                            Los .md se dividen por encabezados de nivel 2 (<code>## Sección</code>).
                        </div>
                        @error('archivo')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="titulo" class="form-label fw-semibold small">Título base del manual <span class="text-muted fw-normal">(opcional)</span></label>
                        <input type="text" name="titulo" id="titulo"
                               value="{{ old('titulo') }}"
                               class="form-control @error('titulo') is-invalid @enderror"
                               maxlength="150" placeholder="Si se deja vacío, se detecta del documento o del nombre del archivo">
                        @error('titulo')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="palabras_clave" class="form-label fw-semibold small">Palabras clave <span class="text-muted fw-normal">(opcional)</span></label>
                        <input type="text" name="palabras_clave" id="palabras_clave"
                               value="{{ old('palabras_clave') }}"
                               class="form-control @error('palabras_clave') is-invalid @enderror"
                               maxlength="200" placeholder="Ejemplo: impresora toner atascos red">
                        <div class="form-text">Si se deja vacío, se proponen a partir del título. Podrá ajustarlas antes de confirmar.</div>
                        @error('palabras_clave')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('kb.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-search me-1"></i> Extraer texto y previsualizar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold"><i class="bi bi-tags text-primary me-1"></i> Clasificación inicial</h6>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="id_servicio" class="form-label fw-semibold small">Servicio</label>
                    <select name="id_servicio" id="id_servicio" form="form-importar-manual"
                            class="form-select @error('id_servicio') is-invalid @enderror" required>
                        <option value="">Seleccione un servicio</option>
                        @foreach ($servicios as $servicio)
                            <option value="{{ $servicio->id_servicio }}" @selected((string) old('id_servicio') === (string) $servicio->id_servicio)>
                                {{ $servicio->nombre }}
                            </option>
                        @endforeach
                    </select>
                    @error('id_servicio')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label for="id_categoria" class="form-label fw-semibold small">Categoría</label>
                    <select name="id_categoria" id="id_categoria" form="form-importar-manual"
                            class="form-select @error('id_categoria') is-invalid @enderror" required>
                        <option value="">Seleccione un servicio primero</option>
                        @foreach ($categorias as $categoria)
                            <option value="{{ $categoria->id_categoria }}" data-service="{{ $categoria->id_servicio_default }}"
                                @selected((string) old('id_categoria') === (string) $categoria->id_categoria)>
                                {{ $categoria->nombre }}
                            </option>
                        @endforeach
                    </select>
                    @error('id_categoria')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-0">
                    <label for="tipo_documento" class="form-label fw-semibold small">Tipo de documento</label>
                    <select name="tipo_documento" id="tipo_documento" form="form-importar-manual"
                            class="form-select @error('tipo_documento') is-invalid @enderror" required>
                        <option value="">Seleccione el tipo</option>
                        @foreach ($tiposDocumento as $valor => $etiqueta)
                            <option value="{{ $valor }}" @selected(old('tipo_documento', 'Manual') === $valor)>
                                {{ $etiqueta }}
                            </option>
                        @endforeach
                    </select>
                    @error('tipo_documento')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        <div class="card rag-box p-3">
            <h6 class="fw-bold text-primary"><i class="bi bi-lightbulb me-1"></i> Cómo funciona</h6>
            <ol class="small text-muted mb-0 ps-3">
                <li>Se extrae el texto del documento (sin modificarlo).</li>
                <li>Se revisa y ajusta el título, síntomas y fragmentos.</li>
                <li>Al confirmar se crean artículos activos por sección y se guarda el archivo original en almacenamiento privado.</li>
                <li>El contenido queda disponible de inmediato para la búsqueda FULLTEXT y el asistente RAG.</li>
            </ol>
        </div>
    </div>
</div>

<script src="{{ asset('assets/js/kb-importar.js') }}"></script>
@endsection
