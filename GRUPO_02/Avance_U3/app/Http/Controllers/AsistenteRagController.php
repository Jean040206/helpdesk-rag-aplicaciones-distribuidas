<?php

namespace App\Http\Controllers;

use App\Enums\MetodoIa;
use App\Http\Requests\RagDecisionRequest;
use App\Models\Auditoria;
use App\Models\Categoria;
use App\Models\EvaluacionRag;
use App\Models\Prioridad;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Services\Rag\AsistenteRagService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AsistenteRagController extends Controller
{
    use AuthorizesRequests;

    public function generate(
        Request $request,
        Ticket $ticket,
        AsistenteRagService $asistente
    ): RedirectResponse {
        $this->authorize('generateRag', $ticket);

        $datos = $request->validate([
            'metodo_ia' => ['nullable', Rule::enum(MetodoIa::class)],
        ]);

        $metodo = isset($datos['metodo_ia'])
            ? MetodoIa::from((string) $datos['metodo_ia'])
            : MetodoIa::AsistenteRag;

        $evaluacion = $asistente->generar($ticket, $request->user(), $metodo);

        $esRag = $metodo === MetodoIa::AsistenteRag;

        if ($evaluacion->estado === 'exitosa') {
            Auditoria::registrar(
                'Asistente RAG',
                $esRag ? 'GENERAR_RECOMENDACION_RAG' : 'GENERAR_RECOMENDACION_IA',
                'Se generó una recomendación con el método «'.$metodo->etiqueta().'» para el ticket '
                    .$ticket->codigo_ticket.' (evaluación #'.$evaluacion->id_evaluacion_rag.').',
                $request->user()->id_usuario
            );

            return redirect()
                ->route('tickets.show', $ticket)
                ->with(
                    'status',
                    $esRag
                        ? 'Recomendación RAG generada correctamente.'
                        : 'Recomendación generada correctamente con el método «'.$metodo->etiqueta().'».'
                )
                ->withFragment('rag');
        }

        Auditoria::registrar(
            'Asistente RAG',
            $esRag ? 'ERROR_RECOMENDACION_RAG' : 'ERROR_RECOMENDACION_IA',
            'Falló la generación con el método «'.$metodo->etiqueta().'» del ticket '.$ticket->codigo_ticket.': '
                .Str::limit((string) $evaluacion->error_mensaje, 180, ''),
            $request->user()->id_usuario
        );

        return redirect()
            ->route('tickets.show', $ticket)
            ->with(
                'error',
                'No se pudo generar la recomendación: '
                    .Str::limit((string) $evaluacion->error_mensaje, 300, '')
            )
            ->withFragment('rag');
    }

    public function decide(
        RagDecisionRequest $request,
        Ticket $ticket,
        EvaluacionRag $evaluacion
    ): RedirectResponse {
        $this->authorize('decideRag', $ticket);

        abort_unless(
            (int) $evaluacion->id_ticket === (int) $ticket->id_ticket,
            404
        );

        if ($evaluacion->estado !== 'exitosa') {
            return redirect()
                ->route('tickets.show', $ticket)
                ->with('error', 'Solo se pueden decidir recomendaciones generadas correctamente.')
                ->withFragment('rag');
        }

        if ($evaluacion->decision_tecnico !== 'Pendiente') {
            return redirect()
                ->route('tickets.show', $ticket)
                ->with('error', 'Esta recomendación ya tiene una decisión registrada.')
                ->withFragment('rag');
        }

        $datos = $request->validated();
        $decision = (string) $datos['decision_tecnico'];
        $solucion = trim((string) ($datos['solucion_final_tecnico'] ?? ''));

        if ($decision === 'Aceptada' && $solucion === '') {
            $solucion = (string) $evaluacion->solucion_recomendada;
        }

        $comentario = trim((string) ($datos['comentario_tecnico'] ?? ''));

        $evaluacion->update([
            'decision_tecnico' => $decision,
            'solucion_final_tecnico' => $solucion !== '' ? $solucion : null,
            'comentario_tecnico' => $comentario !== '' ? $comentario : null,
            'id_tecnico_evaluador' => $request->user()->id_usuario,
            'fecha_decision' => now(),
        ]);

        Auditoria::registrar(
            'Asistente RAG',
            'DECISION_RAG',
            'Evaluación #'.$evaluacion->id_evaluacion_rag.' del ticket '
                .$ticket->codigo_ticket.': '.$decision.'.',
            $request->user()->id_usuario
        );

        return redirect()
            ->route('tickets.show', $ticket)
            ->with('status', 'Decisión registrada correctamente.')
            ->withFragment('rag');
    }

    public function apply(Request $request, Ticket $ticket, EvaluacionRag $evaluacion): RedirectResponse
    {
        $this->authorize('decideRag', $ticket);

        abort_unless(
            (int) $evaluacion->id_ticket === (int) $ticket->id_ticket,
            404
        );

        if ($evaluacion->estado !== 'exitosa') {
            return redirect()
                ->route('tickets.show', $ticket)
                ->with('error', 'Solo se pueden aplicar sugerencias de recomendaciones generadas correctamente.')
                ->withFragment('rag');
        }

        if ($evaluacion->decision_tecnico === 'Descartada') {
            return redirect()
                ->route('tickets.show', $ticket)
                ->with('error', 'La recomendación fue descartada; no se pueden aplicar sus sugerencias.')
                ->withFragment('rag');
        }

        $nombreServicio = trim((string) $evaluacion->servicio_sugerido);
        $nombreCategoria = trim((string) $evaluacion->categoria_sugerida);
        $nombrePrioridad = trim((string) $evaluacion->prioridad_sugerida);

        if ($nombreServicio === '' || $nombreCategoria === '' || $nombrePrioridad === '') {
            return redirect()
                ->route('tickets.show', $ticket)
                ->with('error', 'La recomendación no contiene servicio, categoría y prioridad sugeridos completos.')
                ->withFragment('rag');
        }

        $servicio = Servicio::query()
            ->where('activo', true)
            ->where(function ($query) use ($nombreServicio): void {
                $query->where('nombre', $nombreServicio)
                    ->orWhere('codigo_servicio', strtoupper($nombreServicio));
            })
            ->first();

        if (! $servicio) {
            return redirect()
                ->route('tickets.show', $ticket)
                ->with('error', 'El servicio sugerido "'.$nombreServicio.'" no existe o está inactivo.')
                ->withFragment('rag');
        }

        $categoria = Categoria::query()
            ->where('nombre', $nombreCategoria)
            ->where('id_servicio_default', $servicio->id_servicio)
            ->first();

        if (! $categoria) {
            return redirect()
                ->route('tickets.show', $ticket)
                ->with('error', 'La categoría sugerida "'.$nombreCategoria.'" no pertenece al servicio sugerido.')
                ->withFragment('rag');
        }

        $prioridad = Prioridad::query()
            ->where('nombre', $nombrePrioridad)
            ->first();

        if (! $prioridad) {
            return redirect()
                ->route('tickets.show', $ticket)
                ->with('error', 'La prioridad sugerida "'.$nombrePrioridad.'" no existe en el catálogo.')
                ->withFragment('rag');
        }

        $sinCambios = (int) $ticket->id_servicio === (int) $servicio->id_servicio
            && (int) $ticket->id_categoria === (int) $categoria->id_categoria
            && (int) $ticket->id_prioridad === (int) $prioridad->id_prioridad;

        if ($sinCambios) {
            return redirect()
                ->route('tickets.show', $ticket)
                ->with('status', 'El ticket ya tiene aplicada la clasificación sugerida.')
                ->withFragment('rag');
        }

        $ticket->update([
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'id_prioridad' => $prioridad->id_prioridad,
        ]);

        Auditoria::registrar(
            'Asistente RAG',
            'APLICAR_SUGERENCIAS_RAG',
            'Se aplicaron las sugerencias de la evaluación #'.$evaluacion->id_evaluacion_rag
                .' al ticket '.$ticket->codigo_ticket.': servicio '.$servicio->nombre
                .', categoría '.$categoria->nombre.', prioridad '.$prioridad->nombre.'.',
            $request->user()->id_usuario
        );

        return redirect()
            ->route('tickets.show', $ticket)
            ->with('status', 'Clasificación del ticket actualizada con las sugerencias de la recomendación.')
            ->withFragment('rag');
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', EvaluacionRag::class);

        $texto = Str::limit(trim((string) $request->input('q')), 100, '');
        $patron = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto);
        $estado = (string) $request->input('estado');
        $decision = (string) $request->input('decision');

        $evaluaciones = EvaluacionRag::query()
            ->with(['ticket', 'tecnicoEvaluador'])
            ->withCount('fuentes')
            ->when($texto !== '', function ($query) use ($patron): void {
                $query->where(function ($subquery) use ($patron): void {
                    $subquery
                        ->whereHas('ticket', function ($ticketQuery) use ($patron): void {
                            $ticketQuery
                                ->where('codigo_ticket', 'like', "%{$patron}%")
                                ->orWhere('asunto', 'like', "%{$patron}%");
                        })
                        ->orWhere('modelo_utilizado', 'like', "%{$patron}%");
                });
            })
            ->when(
                in_array($estado, ['exitosa', 'error'], true),
                fn ($query) => $query->where('estado', $estado)
            )
            ->when(
                in_array($decision, ['Pendiente', 'Aceptada', 'Modificada', 'Descartada'], true),
                fn ($query) => $query->where('decision_tecnico', $decision)
            )
            ->orderByDesc('fecha_evento')
            ->orderByDesc('id_evaluacion_rag')
            ->paginate(15)
            ->withQueryString();

        return view('rag.index', [
            'evaluaciones' => $evaluaciones,
            'texto' => $texto,
            'estados' => ['exitosa', 'error'],
            'decisiones' => ['Pendiente', 'Aceptada', 'Modificada', 'Descartada'],
        ]);
    }

    public function show(EvaluacionRag $evaluacion): View
    {
        $this->authorize('view', $evaluacion);

        $evaluacion->load(['ticket', 'tecnicoEvaluador', 'fuentes.articulo']);

        return view('rag.show', ['evaluacion' => $evaluacion]);
    }
}
