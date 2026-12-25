<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditoriaController extends Controller
{
    public function index(Request $request): View
    {
        $texto = trim((string) $request->input('q'));
        if (mb_strlen($texto) > 100) {
            $texto = mb_substr($texto, 0, 100);
        }
        $patron = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto);

        $modulo = trim((string) $request->input('modulo'));
        $accion = trim((string) $request->input('accion'));
        $idUsuario = (int) $request->input('id_usuario');
        $desde = trim((string) $request->input('desde'));
        $hasta = trim((string) $request->input('hasta'));
        $fechaValida = static fn (string $valor): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1;

        $auditorias = Auditoria::query()
            ->with('usuario')
            ->when($texto !== '', function ($query) use ($patron): void {
                $query->where(function ($subquery) use ($patron): void {
                    $subquery
                        ->where('descripcion_evento', 'like', "%{$patron}%")
                        ->orWhere('modulo', 'like', "%{$patron}%")
                        ->orWhere('accion', 'like', "%{$patron}%")
                        ->orWhere('ip_origen', 'like', "%{$patron}%")
                        ->orWhereHas('usuario', function ($usuarioQuery) use ($patron): void {
                            $usuarioQuery
                                ->where('nombre_completo', 'like', "%{$patron}%")
                                ->orWhere('email', 'like', "%{$patron}%");
                        });
                });
            })
            ->when($modulo !== '', fn ($query) => $query->where('modulo', $modulo))
            ->when($accion !== '', fn ($query) => $query->where('accion', $accion))
            ->when($idUsuario > 0, fn ($query) => $query->where('id_usuario', $idUsuario))
            ->when($fechaValida($desde), fn ($query) => $query->whereDate('fecha_evento', '>=', $desde))
            ->when($fechaValida($hasta), fn ($query) => $query->whereDate('fecha_evento', '<=', $hasta))
            ->orderByDesc('fecha_evento')
            ->orderByDesc('id_auditoria')
            ->paginate(20)
            ->withQueryString();

        $modulos = Auditoria::query()->distinct()->orderBy('modulo')->pluck('modulo');
        $acciones = Auditoria::query()->distinct()->orderBy('accion')->pluck('accion');
        $usuarios = Usuario::query()
            ->orderBy('nombre_completo')
            ->get(['id_usuario', 'nombre_completo', 'email']);

        return view('admin.auditoria.index', [
            'auditorias' => $auditorias,
            'modulos' => $modulos,
            'acciones' => $acciones,
            'usuarios' => $usuarios,
            'texto' => $texto,
            'modulo' => $modulo,
            'accion' => $accion,
            'idUsuario' => $idUsuario,
            'desde' => $fechaValida($desde) ? $desde : '',
            'hasta' => $fechaValida($hasta) ? $hasta : '',
        ]);
    }
}
