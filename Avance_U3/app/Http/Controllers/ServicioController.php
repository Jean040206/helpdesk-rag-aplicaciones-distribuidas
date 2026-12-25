<?php

namespace App\Http\Controllers;

use App\Http\Requests\ServicioRequest;
use App\Models\Auditoria;
use App\Models\Servicio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ServicioController extends Controller
{
    public function index(Request $request): View
    {
        $texto = Str::limit(trim((string) $request->input('q')), 100, '');
        $patron = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto);
        $estado = (string) $request->input('estado');

        $servicios = Servicio::query()
            ->withCount(['tickets', 'categorias', 'articulos'])
            ->when($texto !== '', function ($query) use ($patron): void {
                $query->where(function ($subquery) use ($patron): void {
                    $subquery
                        ->where('codigo_servicio', 'like', "%{$patron}%")
                        ->orWhere('nombre', 'like', "%{$patron}%")
                        ->orWhere('descripcion', 'like', "%{$patron}%");
                });
            })
            ->when(
                in_array($estado, ['activo', 'inactivo'], true),
                fn ($query) => $query->where('activo', $estado === 'activo')
            )
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        return view('admin.servicios.index', [
            'servicios' => $servicios,
            'texto' => $texto,
            'estado' => in_array($estado, ['activo', 'inactivo'], true) ? $estado : '',
        ]);
    }

    public function create(): View
    {
        return view('admin.servicios.create', [
            'servicio' => new Servicio(['activo' => true]),
        ]);
    }

    public function store(ServicioRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        $servicio = Servicio::create([
            'codigo_servicio' => $datos['codigo_servicio'],
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'],
            'activo' => $datos['activo'] ?? true,
        ]);

        Auditoria::registrar(
            'Administración',
            'REGISTRO_SERVICIO',
            'Se registró el servicio '.$servicio->codigo_servicio.' - '.$servicio->nombre.'.',
            $request->user()->id_usuario
        );

        return redirect()
            ->route('admin.servicios.index')
            ->with('status', 'Servicio registrado correctamente.');
    }

    public function edit(Servicio $servicio): View
    {
        return view('admin.servicios.edit', [
            'servicio' => $servicio,
        ]);
    }

    public function update(ServicioRequest $request, Servicio $servicio): RedirectResponse
    {
        $datos = $request->validated();

        $servicio->update([
            'codigo_servicio' => $datos['codigo_servicio'],
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'],
            'activo' => $datos['activo'] ?? $servicio->activo,
        ]);

        Auditoria::registrar(
            'Administración',
            'ACTUALIZACION_SERVICIO',
            'Se actualizó el servicio '.$servicio->codigo_servicio.' - '.$servicio->nombre.'.',
            $request->user()->id_usuario
        );

        return redirect()
            ->route('admin.servicios.index')
            ->with('status', 'Servicio actualizado correctamente.');
    }

    public function toggle(Request $request, Servicio $servicio): RedirectResponse
    {
        $servicio->update(['activo' => ! $servicio->activo]);

        $accion = $servicio->activo ? 'ACTIVACION_SERVICIO' : 'DESACTIVACION_SERVICIO';

        Auditoria::registrar(
            'Administración',
            $accion,
            'Servicio '.$servicio->codigo_servicio.' - '.$servicio->nombre
                .($servicio->activo ? ' activado.' : ' desactivado.'),
            $request->user()->id_usuario
        );

        return redirect()
            ->route('admin.servicios.index')
            ->with('status', $servicio->activo
                ? 'Servicio activado correctamente.'
                : 'Servicio desactivado correctamente.');
    }
}
