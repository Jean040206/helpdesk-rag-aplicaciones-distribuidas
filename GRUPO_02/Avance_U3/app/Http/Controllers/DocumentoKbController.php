<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\BaseConocimiento;
use App\Models\Categoria;
use App\Models\Servicio;
use App\Services\Kb\DocumentoManualExtractor;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentoKbController extends Controller
{
    use AuthorizesRequests;

    private const MAX_FRAGMENTOS = 30;

    public function create(): View
    {
        $this->authorize('create', BaseConocimiento::class);

        return view('kb.importar', [
            'servicios' => Servicio::query()->where('activo', true)->orderBy('nombre')->get(),
            'categorias' => Categoria::query()->orderBy('nombre')->get(),
            'tiposDocumento' => BaseConocimiento::TIPOS_DOCUMENTO,
        ]);
    }

    public function preview(Request $request, DocumentoManualExtractor $extractor): View|RedirectResponse
    {
        $this->authorize('create', BaseConocimiento::class);

        $datos = $request->validate([
            'archivo' => [
                'required',
                'file',
                'max:5120',
                'extensions:pdf,md',
                'mimetypes:application/pdf,text/plain,text/markdown,text/x-markdown,application/octet-stream',
            ],
            'id_servicio' => ['required', 'integer', 'exists:servicios,id_servicio'],
            'id_categoria' => [
                'required',
                'integer',
                Rule::exists('categorias', 'id_categoria')
                    ->where(fn ($query) => $query->where('id_servicio_default', $request->integer('id_servicio'))),
            ],
            'tipo_documento' => ['required', Rule::in(array_keys(BaseConocimiento::TIPOS_DOCUMENTO))],
            'titulo' => ['nullable', 'string', 'max:150'],
            'palabras_clave' => ['nullable', 'string', 'max:200'],
        ], [
            'archivo.required' => 'Seleccione un archivo PDF o Markdown (.md).',
            'archivo.file' => 'El archivo seleccionado no es válido.',
            'archivo.max' => 'El archivo no puede superar los 5 MB.',
            'archivo.extensions' => 'Solo se admiten archivos PDF o Markdown (.md).',
            'archivo.mimetypes' => 'El contenido del archivo no corresponde a un PDF o Markdown válido.',
            'id_servicio.required' => 'Seleccione el servicio al que pertenece el manual.',
            'id_servicio.exists' => 'El servicio seleccionado no es válido.',
            'id_categoria.required' => 'Seleccione la categoría del manual.',
            'id_categoria.exists' => 'La categoría seleccionada no pertenece al servicio indicado.',
            'tipo_documento.required' => 'Seleccione el tipo de documento.',
            'tipo_documento.in' => 'El tipo de documento seleccionado no es válido.',
        ]);

        $archivo = $request->file('archivo');
        $extension = strtolower((string) $archivo->getClientOriginalExtension());

        if (! in_array($extension, ['pdf', 'md'], true)) {
            return back()->withInput()->withErrors(['archivo' => 'Solo se admiten archivos PDF o Markdown (.md).']);
        }

        $original = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', basename($archivo->getClientOriginalName())));
        $original = Str::limit($original !== '' ? $original : 'documento.'.$extension, 255, '');
        $hash = hash_file('sha256', $archivo->getRealPath());
        $mime = (string) ($archivo->getMimeType() ?: 'application/octet-stream');
        $tamano = (int) $archivo->getSize();
        $token = (string) Str::uuid();

        $rutaTemporal = $archivo->storeAs('importaciones_kb', $token.'.'.$extension, 'local');

        if (! is_string($rutaTemporal) || $rutaTemporal === '') {
            return back()->withInput()->withErrors(['archivo' => 'No se pudo almacenar temporalmente el archivo. Intente nuevamente.']);
        }

        try {
            $texto = $extractor->extraer(Storage::disk('local')->path($rutaTemporal), $extension);
        } catch (RuntimeException $e) {
            Storage::disk('local')->delete($rutaTemporal);

            return back()->withInput()->withErrors(['archivo' => $e->getMessage()]);
        }

        $tituloBase = trim((string) ($datos['titulo'] ?? ''));
        if ($tituloBase === '') {
            $tituloBase = $extractor->tituloSugerido($texto, $extension, $original);
        }
        $tituloBase = Str::limit($tituloBase, 150, '');

        $palabrasClave = trim((string) ($datos['palabras_clave'] ?? ''));
        if ($palabrasClave === '') {
            $palabrasClave = $extractor->palabrasClaveSugeridas($tituloBase);
        }

        $fragmentos = $extractor->fragmentar($texto, $extension, $tituloBase);

        if ($fragmentos === []) {
            Storage::disk('local')->delete($rutaTemporal);

            return back()->withInput()->withErrors(['archivo' => 'No se pudo obtener contenido útil del documento.']);
        }

        if (count($fragmentos) > self::MAX_FRAGMENTOS) {
            Storage::disk('local')->delete($rutaTemporal);

            return back()->withInput()->withErrors([
                'archivo' => 'El documento genera más de '.self::MAX_FRAGMENTOS.' fragmentos. Divídalo en archivos más pequeños para importarlo.',
            ]);
        }

        $sintomas = 'Manual importado "'.$tituloBase.'" ('.$original.'). Contenido de '
            .count($fragmentos).' fragmento(s) disponible para consulta y recuperación RAG.';
        $sintomas = Str::limit($sintomas, 5000, '');

        $meta = [
            'token' => $token,
            'id_usuario' => (int) $request->user()->id_usuario,
            'archivo_original' => $original,
            'archivo_temporal' => $rutaTemporal,
            'archivo_extension' => $extension,
            'archivo_hash' => $hash,
            'archivo_mime' => Str::limit($mime, 100, ''),
            'archivo_tamano' => $tamano,
            'id_servicio' => (int) $datos['id_servicio'],
            'id_categoria' => (int) $datos['id_categoria'],
            'tipo_documento' => $datos['tipo_documento'],
            'titulo_base' => $tituloBase,
            'palabras_clave' => $palabrasClave,
            'sintomas_problema' => $sintomas,
            'fragmentos' => $fragmentos,
        ];

        Storage::disk('local')->put(
            'importaciones_kb/'.$token.'.json',
            json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );

        return view('kb.importar_preview', [
            'token' => $token,
            'meta' => $meta,
            'fragmentos' => $fragmentos,
            'servicios' => Servicio::query()->where('activo', true)->orderBy('nombre')->get(),
            'categorias' => Categoria::query()->orderBy('nombre')->get(),
            'tiposDocumento' => BaseConocimiento::TIPOS_DOCUMENTO,
            'sintomas' => $sintomas,
            'palabrasClave' => $palabrasClave,
            'tituloBase' => $tituloBase,
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $this->authorize('create', BaseConocimiento::class);

        $datos = $request->validate([
            'token' => ['required', 'uuid'],
            'id_servicio' => ['required', 'integer', 'exists:servicios,id_servicio'],
            'id_categoria' => [
                'required',
                'integer',
                Rule::exists('categorias', 'id_categoria')
                    ->where(fn ($query) => $query->where('id_servicio_default', $request->integer('id_servicio'))),
            ],
            'tipo_documento' => ['required', Rule::in(array_keys(BaseConocimiento::TIPOS_DOCUMENTO))],
            'sintomas_problema' => ['required', 'string', 'min:20', 'max:5000'],
            'palabras_clave' => ['required', 'string', 'min:3', 'max:200'],
            'fragmentos' => ['required', 'array', 'min:1', 'max:'.self::MAX_FRAGMENTOS],
            'fragmentos.*.titulo' => ['required', 'string', 'min:3', 'max:180'],
            'fragmentos.*.contenido' => ['required', 'string', 'min:20', 'max:9000'],
        ], [
            'token.*' => 'La sesión de importación no es válida. Cargue nuevamente el documento.',
            'id_servicio.required' => 'Seleccione el servicio al que pertenece el manual.',
            'id_servicio.exists' => 'El servicio seleccionado no es válido.',
            'id_categoria.required' => 'Seleccione la categoría del manual.',
            'id_categoria.exists' => 'La categoría seleccionada no pertenece al servicio indicado.',
            'tipo_documento.required' => 'Seleccione el tipo de documento.',
            'tipo_documento.in' => 'El tipo de documento seleccionado no es válido.',
            'sintomas_problema.required' => 'Describa los síntomas o el problema que resuelve el manual.',
            'sintomas_problema.min' => 'Los síntomas deben tener al menos 20 caracteres.',
            'sintomas_problema.max' => 'Los síntomas no pueden superar los 5000 caracteres.',
            'palabras_clave.required' => 'Ingrese palabras clave para la búsqueda.',
            'palabras_clave.min' => 'Las palabras clave deben tener al menos 3 caracteres.',
            'palabras_clave.max' => 'Las palabras clave no pueden superar los 200 caracteres.',
            'fragmentos.required' => 'No se recibieron fragmentos del documento.',
            'fragmentos.*.titulo.required' => 'Cada fragmento debe tener un título.',
            'fragmentos.*.titulo.min' => 'El título del fragmento debe tener al menos 3 caracteres.',
            'fragmentos.*.titulo.max' => 'El título del fragmento no puede superar los 180 caracteres.',
            'fragmentos.*.contenido.required' => 'Cada fragmento debe tener contenido.',
            'fragmentos.*.contenido.min' => 'El contenido del fragmento debe tener al menos 20 caracteres.',
            'fragmentos.*.contenido.max' => 'El contenido del fragmento no puede superar los 9000 caracteres.',
        ]);

        $token = $datos['token'];
        $rutaMeta = 'importaciones_kb/'.$token.'.json';
        $disco = Storage::disk('local');

        if (! $disco->exists($rutaMeta)) {
            return redirect()
                ->route('kb.importar')
                ->withErrors(['archivo' => 'La importación expiró o no existe. Cargue nuevamente el documento.']);
        }

        $meta = json_decode((string) $disco->get($rutaMeta), true);

        if (! is_array($meta)
            || (int) ($meta['id_usuario'] ?? 0) !== (int) $request->user()->id_usuario
            || empty($meta['archivo_temporal'])
            || empty($meta['archivo_extension'])) {
            $disco->delete($rutaMeta);

            return redirect()
                ->route('kb.importar')
                ->withErrors(['archivo' => 'La importación no es válida para su usuario. Cargue nuevamente el documento.']);
        }

        $rutaTemporal = (string) $meta['archivo_temporal'];
        $extension = (string) $meta['archivo_extension'];
        $rutaPermanente = 'documentos_kb/'.$meta['archivo_hash'].'.'.$extension;

        if (! $disco->exists($rutaTemporal)) {
            $disco->delete($rutaMeta);

            return redirect()
                ->route('kb.importar')
                ->withErrors(['archivo' => 'El archivo temporal ya no está disponible. Cargue nuevamente el documento.']);
        }

        if (hash_file('sha256', $disco->path($rutaTemporal)) !== $meta['archivo_hash']) {
            $disco->delete([$rutaTemporal, $rutaMeta]);

            return redirect()
                ->route('kb.importar')
                ->withErrors(['archivo' => 'El archivo temporal fue alterado. Cargue nuevamente el documento.']);
        }

        if (! $disco->exists($rutaPermanente) && ! $disco->move($rutaTemporal, $rutaPermanente)) {
            return redirect()
                ->route('kb.importar')
                ->withErrors(['archivo' => 'No se pudo guardar el documento original. Intente nuevamente.']);
        }

        $disco->delete($rutaTemporal);

        $primerArticulo = null;
        $cantidad = 0;

        DB::transaction(function () use ($request, $datos, $meta, $rutaPermanente, $token, &$primerArticulo, &$cantidad): void {
            foreach ($datos['fragmentos'] as $fragmento) {
                $articulo = BaseConocimiento::create([
                    'codigo_articulo' => $this->generarCodigo(),
                    'id_servicio' => (int) $datos['id_servicio'],
                    'id_categoria' => (int) $datos['id_categoria'],
                    'id_autor' => (int) $request->user()->id_usuario,
                    'tipo_documento' => $datos['tipo_documento'],
                    'titulo' => Str::limit(trim((string) $fragmento['titulo']), 180, ''),
                    'sintomas_problema' => trim((string) $datos['sintomas_problema']),
                    'pasos_solucion' => trim((string) $fragmento['contenido']),
                    'palabras_clave' => trim((string) $datos['palabras_clave']),
                    'activo' => true,
                    'archivo_original' => $meta['archivo_original'],
                    'archivo_ruta' => $rutaPermanente,
                    'archivo_hash' => $meta['archivo_hash'],
                    'archivo_mime' => $meta['archivo_mime'],
                    'archivo_tamano' => (int) $meta['archivo_tamano'],
                    'documento_grupo' => $token,
                ]);

                $primerArticulo ??= $articulo;
                $cantidad++;
            }
        });

        $disco->delete($rutaMeta);

        Auditoria::registrar(
            'Base de conocimiento',
            'IMPORTAR_DOCUMENTO_KB',
            'Se importó el documento "'.$meta['archivo_original'].'" ('.$cantidad.' fragmento(s), hash '
                .substr((string) $meta['archivo_hash'], 0, 12).').',
            $request->user()->id_usuario
        );

        return redirect()
            ->route('kb.show', $primerArticulo)
            ->with('status', 'Documento importado correctamente: se crearon '.$cantidad.' artículo(s) de conocimiento.');
    }

    public function download(BaseConocimiento $articulo): StreamedResponse
    {
        $this->authorize('view', $articulo);

        abort_if(blank($articulo->archivo_ruta), 404);

        $disco = Storage::disk('local');

        abort_unless($disco->exists($articulo->archivo_ruta), 404);

        return $disco->download(
            $articulo->archivo_ruta,
            $articulo->archivo_original ?: basename($articulo->archivo_ruta)
        );
    }

    private function generarCodigo(): string
    {
        $prefijo = 'KB-'.now()->year.'-';
        $secuencia = 1;

        do {
            $codigo = sprintf('%s%03d', $prefijo, $secuencia);
            $secuencia++;
        } while (BaseConocimiento::where('codigo_articulo', $codigo)->exists());

        return $codigo;
    }
}
