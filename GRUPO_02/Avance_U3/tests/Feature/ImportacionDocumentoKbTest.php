<?php

namespace Tests\Feature;

use App\Models\BaseConocimiento;
use App\Models\Categoria;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Models\Usuario;
use App\Services\Rag\KnowledgeRetriever;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ResetsTruncatedDatabase;
use Tests\TestCase;

class ImportacionDocumentoKbTest extends TestCase
{
    use DatabaseTruncation, ResetsTruncatedDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_supervisor_can_import_markdown_manual_by_sections_and_it_is_searchable(): void
    {
        $servicio = Servicio::where('codigo_servicio', 'SRV-IMP')->firstOrFail();
        $categoria = Categoria::where('id_servicio_default', $servicio->id_servicio)->firstOrFail();
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $totalInicial = BaseConocimiento::count();

        $contenido = "# Manual de impresoras\n\n"
            ."Guía general para la atención de impresoras multifuncionales del campus universitario.\n\n"
            ."## Atasco de papel\n\n"
            .'Si la impresora muestra un atasco de papel, abra la bandeja frontal, retire las hojas atascadas con cuidado '
            ."y verifique que la cola de impresión no tenga trabajos pendientes. Luego cierre la bandeja y reinicie el equipo.\n\n"
            ."## Error de red\n\n"
            .'Cuando aparece un error de conexión de red, revise el cable Ethernet, confirme la dirección IP asignada '
            .'y reinicie el servicio de cola de impresión. Si persiste, verifique el puerto del switch.';

        $archivo = UploadedFile::fake()
            ->createWithContent('manual_impresoras.md', $contenido)
            ->mimeType('text/markdown');

        $preview = $this->actingAs($supervisor)->post(route('kb.importar.preview'), [
            'archivo' => $archivo,
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'tipo_documento' => 'Manual',
        ]);

        $preview->assertOk()
            ->assertViewIs('kb.importar_preview')
            ->assertSee('manual_impresoras.md')
            ->assertSee('Atasco de papel')
            ->assertSee('Error de red');

        $fragmentos = $preview->viewData('fragmentos');
        $token = $preview->viewData('token');

        $this->assertCount(3, $fragmentos);
        $this->assertSame('Manual de impresoras — Atasco de papel', $fragmentos[1]['titulo']);
        $this->assertStringContainsString('atasco de papel', $fragmentos[1]['contenido']);
        Storage::disk('local')->assertExists('importaciones_kb/'.$token.'.json');
        Storage::disk('local')->assertExists('importaciones_kb/'.$token.'.md');

        $confirm = $this->actingAs($supervisor)->post(route('kb.importar.confirm'), [
            'token' => $token,
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'tipo_documento' => 'Manual',
            'sintomas_problema' => 'Problemas de atasco de papel, cola de impresión y conectividad en impresoras multifuncionales.',
            'palabras_clave' => 'impresora toner atasco papel red cola',
            'fragmentos' => array_map(fn (array $fragmento) => [
                'titulo' => $fragmento['titulo'],
                'contenido' => $fragmento['contenido'],
            ], $fragmentos),
        ]);

        $importados = BaseConocimiento::where('documento_grupo', $token)->orderBy('id_articulo')->get();

        $this->assertCount(3, $importados);
        $this->assertSame($totalInicial + 3, BaseConocimiento::count());
        $confirm->assertRedirect(route('kb.show', $importados->first()))
            ->assertSessionHas('status');

        $hash = hash('sha256', $contenido);
        $articulo = $importados->first();

        $this->assertSame('manual_impresoras.md', $articulo->archivo_original);
        $this->assertSame('documentos_kb/'.$hash.'.md', $articulo->archivo_ruta);
        $this->assertSame($hash, $articulo->archivo_hash);
        $this->assertSame(strlen($contenido), $articulo->archivo_tamano);
        $this->assertSame('Manual', $articulo->tipo_documento);
        $this->assertTrue($articulo->activo);
        Storage::disk('local')->assertExists('documentos_kb/'.$hash.'.md');
        Storage::disk('local')->assertMissing('importaciones_kb/'.$token.'.md');
        Storage::disk('local')->assertMissing('importaciones_kb/'.$token.'.json');

        $this->assertSame(
            ['Manual de impresoras (Introducción)', 'Manual de impresoras — Atasco de papel', 'Manual de impresoras — Error de red'],
            $importados->pluck('titulo')->all()
        );

        $this->assertDatabaseHas('auditoria', [
            'modulo' => 'Base de conocimiento',
            'accion' => 'IMPORTAR_DOCUMENTO_KB',
            'id_usuario' => $supervisor->id_usuario,
        ]);

        // Búsqueda FULLTEXT visible en la base de conocimiento.
        $this->actingAs($this->usuario('tecnico1.demo@demo.test'))
            ->get(route('kb.index', ['q' => 'toner']))
            ->assertOk()
            ->assertSee('Manual de impresoras — Atasco de papel');

        // Recuperación RAG sobre las secciones importadas.
        $ticket = Ticket::where('codigo_ticket', 'TKT-2026-0003')->firstOrFail();
        $ticket->update([
            'asunto' => 'Atasco de papel en impresora',
            'descripcion' => 'La impresora multifuncional muestra atasco de papel y no imprime.',
        ]);

        $fuentes = app(KnowledgeRetriever::class)->recuperar($ticket->fresh());

        $this->assertTrue($fuentes->contains('id_articulo', $importados[1]->id_articulo));

        // Descarga del original autorizada para técnicos y denegada para solicitantes.
        $this->actingAs($this->usuario('tecnico1.demo@demo.test'))
            ->get(route('kb.documento.download', $articulo))
            ->assertOk()
            ->assertDownload('manual_impresoras.md');

        $this->actingAs($this->usuario('docente.demo@demo.test'))
            ->get(route('kb.documento.download', $articulo))
            ->assertForbidden();
    }

    public function test_admin_can_preview_and_confirm_a_pdf_manual(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');
        $servicio = Servicio::where('codigo_servicio', 'SRV-RED')->firstOrFail();
        $categoria = Categoria::where('id_servicio_default', $servicio->id_servicio)->firstOrFail();

        $pdf = $this->pdfMinimo(
            'Manual de red: si no hay conexion revise el cable Ethernet, la direccion IP y el puerto del switch.'
        );

        $archivo = UploadedFile::fake()
            ->createWithContent('manual_red.pdf', $pdf)
            ->mimeType('application/pdf');

        $preview = $this->actingAs($admin)->post(route('kb.importar.preview'), [
            'archivo' => $archivo,
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'tipo_documento' => 'Manual',
            'titulo' => 'Manual de red institucional',
            'palabras_clave' => 'red cable ethernet ip switch',
        ]);

        $preview->assertOk()
            ->assertViewIs('kb.importar_preview')
            ->assertSee('manual_red.pdf')
            ->assertSee('Manual de red institucional')
            ->assertSee('cable Ethernet');

        $fragmentos = $preview->viewData('fragmentos');
        $token = $preview->viewData('token');

        $this->assertNotEmpty($fragmentos);
        $this->assertStringContainsString('direccion IP', $fragmentos[0]['contenido']);

        $confirm = $this->actingAs($admin)->post(route('kb.importar.confirm'), [
            'token' => $token,
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'tipo_documento' => 'Manual',
            'sintomas_problema' => 'El equipo no tiene conectividad de red en la oficina o laboratorio.',
            'palabras_clave' => 'red cable ethernet ip switch',
            'fragmentos' => array_map(fn (array $fragmento) => [
                'titulo' => $fragmento['titulo'],
                'contenido' => $fragmento['contenido'],
            ], $fragmentos),
        ]);

        $articulo = BaseConocimiento::where('documento_grupo', $token)->firstOrFail();

        $confirm->assertRedirect(route('kb.show', $articulo));
        $this->assertSame('manual_red.pdf', $articulo->archivo_original);
        $this->assertSame('documentos_kb/'.$articulo->archivo_hash.'.pdf', $articulo->archivo_ruta);
        $this->assertSame(hash('sha256', $pdf), $articulo->archivo_hash);
        Storage::disk('local')->assertExists($articulo->archivo_ruta);

        $this->actingAs($admin)
            ->get(route('kb.show', $articulo))
            ->assertOk()
            ->assertSee('Documento original')
            ->assertSee('Descargar archivo original');
    }

    public function test_import_rejects_unsupported_files_empty_content_and_too_many_fragments(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $servicio = Servicio::where('codigo_servicio', 'SRV-IMP')->firstOrFail();
        $categoria = Categoria::where('id_servicio_default', $servicio->id_servicio)->firstOrFail();

        $base = [
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'tipo_documento' => 'Manual',
        ];

        $this->actingAs($supervisor)->post(route('kb.importar.preview'), $base + [
            'archivo' => UploadedFile::fake()->createWithContent('script.txt', str_repeat('texto no permitido ', 5)),
        ])->assertSessionHasErrors('archivo');

        $this->actingAs($supervisor)->post(route('kb.importar.preview'), $base + [
            'archivo' => UploadedFile::fake()->createWithContent('corto.md', '# Corto')->mimeType('text/markdown'),
        ])->assertSessionHasErrors('archivo');

        $this->actingAs($supervisor)->post(route('kb.importar.preview'), $base + [
            'archivo' => UploadedFile::fake()->createWithContent('roto.pdf', "%PDF-1.4\nsin contenido util")->mimeType('application/pdf'),
        ])->assertSessionHasErrors('archivo');

        $muchasSecciones = "# Manual enorme\n\n";
        for ($i = 1; $i <= 31; $i++) {
            $muchasSecciones .= "## Secci\u{00F3}n {$i}\n\nContenido de ejemplo suficiente para la secci\u{00F3}n n\u{00FA}mero {$i}.\n\n";
        }

        $this->actingAs($supervisor)->post(route('kb.importar.preview'), $base + [
            'archivo' => UploadedFile::fake()->createWithContent('enorme.md', $muchasSecciones)->mimeType('text/markdown'),
        ])->assertSessionHasErrors('archivo');

        $this->assertSame([], Storage::disk('local')->allFiles('importaciones_kb'));
    }

    public function test_preview_and_confirm_validate_category_membership_and_ownership_of_token(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $admin = $this->usuario('admin.demo@demo.test');
        $servicio = Servicio::where('codigo_servicio', 'SRV-IMP')->firstOrFail();
        $servicioAjeno = Servicio::where('codigo_servicio', 'SRV-RED')->firstOrFail();
        $categoriaAjena = Categoria::where('id_servicio_default', $servicioAjeno->id_servicio)->firstOrFail();
        $categoria = Categoria::where('id_servicio_default', $servicio->id_servicio)->firstOrFail();

        $this->actingAs($supervisor)->post(route('kb.importar.preview'), [
            'archivo' => UploadedFile::fake()
                ->createWithContent('manual.md', "# Manual\n\n## Secci\u{00F3}n\n\nContenido suficiente para validar la categor\u{00ED}a del manual.")
                ->mimeType('text/markdown'),
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoriaAjena->id_categoria,
            'tipo_documento' => 'Manual',
        ])->assertSessionHasErrors('id_categoria');

        $preview = $this->actingAs($supervisor)->post(route('kb.importar.preview'), [
            'archivo' => UploadedFile::fake()
                ->createWithContent('manual.md', "# Manual\n\n## Secci\u{00F3}n\n\nContenido suficiente para validar la categor\u{00ED}a del manual.")
                ->mimeType('text/markdown'),
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'tipo_documento' => 'Manual',
        ]);

        $preview->assertOk();
        $token = $preview->viewData('token');

        // Otro usuario no puede confirmar una importación ajena.
        $this->actingAs($admin)->post(route('kb.importar.confirm'), [
            'token' => $token,
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'tipo_documento' => 'Manual',
            'sintomas_problema' => 'Síntomas suficientes para confirmar el documento importado.',
            'palabras_clave' => 'manual prueba',
            'fragmentos' => [['titulo' => 'Manual', 'contenido' => 'Contenido suficiente para confirmar el documento.']],
        ])->assertRedirect(route('kb.importar'))
            ->assertSessionHasErrors('archivo');

        // El token ajeno quedó invalidado.
        $this->actingAs($supervisor)->post(route('kb.importar.confirm'), [
            'token' => $token,
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'tipo_documento' => 'Manual',
            'sintomas_problema' => 'Síntomas suficientes para confirmar el documento importado.',
            'palabras_clave' => 'manual prueba',
            'fragmentos' => [['titulo' => 'Manual', 'contenido' => 'Contenido suficiente para confirmar el documento.']],
        ])->assertRedirect(route('kb.importar'))
            ->assertSessionHasErrors('archivo');

        $this->assertDatabaseMissing('auditoria', ['accion' => 'IMPORTAR_DOCUMENTO_KB']);
    }

    public function test_only_supervisor_and_admin_can_import_documents(): void
    {
        $rolesNoAutorizados = ['docente.demo@demo.test', 'tecnico1.demo@demo.test'];

        foreach ($rolesNoAutorizados as $email) {
            $usuario = $this->usuario($email);

            if ($email === 'docente.demo@demo.test') {
                $this->actingAs($usuario)->get(route('kb.index'))->assertForbidden();
            } else {
                $this->actingAs($usuario)->get(route('kb.index'))->assertOk()->assertDontSee('Importar manual (PDF/MD)');
            }

            $this->actingAs($usuario)->get(route('kb.importar'))->assertForbidden();
            $this->actingAs($usuario)->post(route('kb.importar.preview'), [])->assertForbidden();
            $this->actingAs($usuario)->post(route('kb.importar.confirm'), [])->assertForbidden();
        }

        $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->get(route('kb.importar'))
            ->assertOk()
            ->assertSee('Importar manual (PDF o Markdown)');

        $this->actingAs($this->usuario('admin.demo@demo.test'))
            ->get(route('kb.importar'))
            ->assertOk();
    }

    private function pdfMinimo(string $texto): string
    {
        $contenido = "BT\n/F1 12 Tf\n72 720 Td\n(".addcslashes($texto, '()\\').") Tj\nET";

        $objetos = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            4 => '<< /Length '.strlen($contenido)." >>\nstream\n".$contenido."\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objetos as $numero => $cuerpo) {
            $offsets[$numero] = strlen($pdf);
            $pdf .= $numero." 0 obj\n".$cuerpo."\nendobj\n";
        }

        $inicioXref = strlen($pdf);
        $pdf .= 'xref'."\n".'0 '.(count($objetos) + 1)."\n";
        $pdf .= "0000000000 65535 f \n";

        foreach (array_keys($objetos) as $numero) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$numero]);
        }

        $pdf .= 'trailer'."\n".'<< /Size '.(count($objetos) + 1).' /Root 1 0 R >>'."\n";
        $pdf .= 'startxref'."\n".$inicioXref."\n%%EOF";

        return $pdf;
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }
}
