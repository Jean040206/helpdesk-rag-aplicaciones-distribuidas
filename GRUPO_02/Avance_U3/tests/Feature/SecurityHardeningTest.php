<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\TicketEvidencia;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_responses_include_security_headers_and_disable_caching(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
        $response->assertHeader('X-XSS-Protection', '0');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $response->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
        $response->assertHeaderMissing('Strict-Transport-Security');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
    }

    public function test_content_security_policy_restricts_scripts_and_frames(): void
    {
        $response = $this->get(route('login'));

        $csp = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("script-src 'self' https://cdn.jsdelivr.net", $csp);
        $this->assertStringContainsString("script-src-attr 'none'", $csp);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net", $csp);
        $this->assertStringContainsString("font-src 'self' data: https://cdn.jsdelivr.net", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);
        $this->assertStringNotContainsString('upgrade-insecure-requests', $csp);
    }

    public function test_error_responses_also_include_security_headers(): void
    {
        $this->get('/ruta-inexistente-para-prueba')
            ->assertNotFound()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_hsts_and_upgrade_are_added_only_for_secure_production_requests(): void
    {
        $this->app['env'] = 'production';

        // La URL absoluta HTTPS hace que Symfony marque la petición como segura.
        $response = $this->get('https://localhost/login');

        $response->assertOk();
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->assertStringContainsString(
            'upgrade-insecure-requests',
            (string) $response->headers->get('Content-Security-Policy')
        );
    }

    public function test_dynamic_titles_are_stripped_and_escaped(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');
        $ticket->update(['codigo_ticket' => 'TKT-<b>x</b>']);

        $response = $this->actingAs($admin)->get(route('tickets.show', $ticket));
        $response->assertOk();

        $html = (string) $response->getContent();
        preg_match('/<title>(.*?)<\/title>/s', $html, $coincidencias);

        $this->assertArrayHasKey(1, $coincidencias);
        $titulo = $coincidencias[1];

        $this->assertStringContainsString('TKT-x', $titulo);
        $this->assertStringNotContainsString('<b>', $titulo);
        $this->assertStringNotContainsString('&lt;b&gt;', $titulo);
    }

    public function test_ticket_search_rejects_overlong_input_and_escapes_like_wildcards(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');

        $this->actingAs($admin)
            ->get(route('tickets.index', ['q' => str_repeat('a', 500)]))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('tickets.index', ['q' => '%']))
            ->assertOk()
            ->assertDontSee('TKT-2026-0001');
    }

    public function test_login_rejects_overlong_password_without_authenticating(): void
    {
        $response = $this->post(route('login.store'), [
            'email' => 'docente.demo@demo.test',
            'password' => str_repeat('a', 300),
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_login_form_contains_csrf_token(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('name="_token"', false);
    }

    public function test_evidence_download_rejects_path_traversal(): void
    {
        Storage::fake('local');

        $admin = $this->usuario('admin.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');

        Storage::disk('local')->put('.env', 'APP_KEY=secreto-de-prueba');

        $evidencia = TicketEvidencia::create([
            'id_ticket' => $ticket->id_ticket,
            'nombre_original' => '..\\..\\.env',
            'ruta_archivo' => 'ticket_evidencias/'.$ticket->id_ticket.'/../../.env',
            'extension' => 'env',
            'tamano_kb' => 1,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('tickets.evidence.download', [$ticket, $evidencia]));

        $response->assertNotFound();
        $response->assertDontSee('APP_KEY=secreto-de-prueba');
    }

    public function test_evidence_download_rejects_files_from_another_ticket(): void
    {
        Storage::fake('local');

        $admin = $this->usuario('admin.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');
        $otroTicket = $this->ticket('TKT-2026-0001');
        $rutaAjena = 'ticket_evidencias/'.$otroTicket->id_ticket.'/ajena.pdf';

        Storage::disk('local')->put($rutaAjena, 'documento de otro ticket');

        $evidencia = TicketEvidencia::create([
            'id_ticket' => $ticket->id_ticket,
            'nombre_original' => 'ajena.pdf',
            'ruta_archivo' => $rutaAjena,
            'extension' => 'pdf',
            'tamano_kb' => 1,
        ]);

        $this->actingAs($admin)
            ->get(route('tickets.evidence.download', [$ticket, $evidencia]))
            ->assertNotFound();
    }

    public function test_evidence_upload_sanitizes_original_filename(): void
    {
        Storage::fake('local');

        $usuario = $this->usuario('docente.demo@demo.test');

        $response = $this->actingAs($usuario)->post(route('tickets.store'), $this->datosTicket([
            'evidencias' => [
                UploadedFile::fake()->create("..\\..\\captura\r\n.png", 10, 'image/png'),
            ],
        ]));

        $ticket = Ticket::query()->latest('id_ticket')->firstOrFail();
        $response->assertRedirect(route('tickets.show', $ticket));

        $evidencia = TicketEvidencia::where('id_ticket', $ticket->id_ticket)->firstOrFail();

        $this->assertSame('captura.png', $evidencia->nombre_original);
        $this->assertSame('png', $evidencia->extension);
        $this->assertStringNotContainsString('..', $evidencia->nombre_original);
        $this->assertStringNotContainsString("\r", $evidencia->nombre_original);
        $this->assertStringNotContainsString("\n", $evidencia->nombre_original);
    }

    public function test_solicitante_cannot_see_aggregate_rag_metrics_or_log(): void
    {
        $solicitante = $this->usuario('docente.demo@demo.test');

        $this->actingAs($solicitante)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Recomendaciones evaluadas')
            ->assertDontSee('Artículos activos');

        $this->actingAs($solicitante)
            ->get(route('rag.index'))
            ->assertForbidden();
    }

    public function test_supervisor_and_admin_keep_access_to_aggregate_metrics(): void
    {
        foreach (['supervisor.demo@demo.test', 'admin.demo@demo.test'] as $email) {
            $this->actingAs($this->usuario($email))
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Recomendaciones evaluadas')
                ->assertSee('Artículos activos');
        }
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }

    private function ticket(string $codigo): Ticket
    {
        return Ticket::where('codigo_ticket', $codigo)->firstOrFail();
    }

    private function datosTicket(array $overrides = []): array
    {
        $ticket = $this->ticket('TKT-2026-0003');

        return array_merge([
            'id_servicio' => $ticket->id_servicio,
            'id_categoria' => $ticket->id_categoria,
            'id_prioridad' => $ticket->id_prioridad,
            'asunto' => 'Incidencia con evidencia adjunta para prueba de seguridad',
            'descripcion' => 'Se adjunta una evidencia cuyo nombre contiene rutas y caracteres de control para validar la sanitización.',
        ], $overrides);
    }
}
