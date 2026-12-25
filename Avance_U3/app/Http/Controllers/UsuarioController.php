<?php

namespace App\Http\Controllers;

use App\Http\Requests\UsuarioRequest;
use App\Models\Auditoria;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class UsuarioController extends Controller
{
    public function create(): View
    {
        return view('admin.usuarios.create', [
            'usuario' => new Usuario(['activo' => true]),
            'roles' => Rol::query()->orderBy('id_rol')->get(),
        ]);
    }

    public function store(UsuarioRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        $usuario = Usuario::create([
            'id_rol' => $datos['id_rol'],
            'codigo_institucional' => $datos['codigo_institucional'],
            'nombre_completo' => $datos['nombre_completo'],
            'email' => $datos['email'],
            'password_hash' => Hash::make($datos['password']),
            'dependencia_oficina' => $datos['dependencia_oficina'],
            'especialidad_ti' => $datos['especialidad_ti'] ?? null,
            'activo' => true,
        ]);

        Auditoria::registrar(
            'Administración',
            'REGISTRO_USUARIO',
            'Se registró el usuario '.$usuario->email.' ('.$usuario->codigo_institucional.').',
            $request->user()->id_usuario
        );

        return redirect()
            ->route('admin.index')
            ->with('status', 'Usuario registrado correctamente.');
    }

    public function edit(Usuario $usuario): View
    {
        return view('admin.usuarios.edit', [
            'usuario' => $usuario,
            'roles' => Rol::query()->orderBy('id_rol')->get(),
        ]);
    }

    public function update(UsuarioRequest $request, Usuario $usuario): RedirectResponse
    {
        $datos = $request->validated();
        $actor = $request->user();

        if ((int) $usuario->id_usuario === (int) $actor->id_usuario
            && (int) $datos['id_rol'] !== (int) $usuario->id_rol) {
            return back()
                ->withInput()
                ->withErrors(['id_rol' => 'No puede cambiar su propio rol de administrador.']);
        }

        $cambios = [
            'id_rol' => $datos['id_rol'],
            'codigo_institucional' => $datos['codigo_institucional'],
            'nombre_completo' => $datos['nombre_completo'],
            'email' => $datos['email'],
            'dependencia_oficina' => $datos['dependencia_oficina'],
            'especialidad_ti' => $datos['especialidad_ti'] ?? null,
        ];

        if (! empty($datos['password'])) {
            $cambios['password_hash'] = Hash::make($datos['password']);
        }

        $usuario->update($cambios);

        Auditoria::registrar(
            'Administración',
            'ACTUALIZACION_USUARIO',
            'Se actualizó el usuario '.$usuario->email.' ('.$usuario->codigo_institucional.').'
                .(! empty($datos['password']) ? ' Se restableció su contraseña.' : ''),
            $actor->id_usuario
        );

        return redirect()
            ->route('admin.index')
            ->with('status', 'Usuario actualizado correctamente.');
    }

    public function toggle(Request $request, Usuario $usuario): RedirectResponse
    {
        $actor = $request->user();

        if ((int) $usuario->id_usuario === (int) $actor->id_usuario) {
            return redirect()
                ->route('admin.index')
                ->with('error', 'No puede desactivar su propia cuenta.');
        }

        if ($usuario->activo && $usuario->hasRole('Administrador')) {
            $administradoresActivos = Usuario::query()
                ->where('activo', true)
                ->whereHas('rol', fn ($query) => $query->where('nombre', 'Administrador'))
                ->count();

            if ($administradoresActivos <= 1) {
                return redirect()
                    ->route('admin.index')
                    ->with('error', 'Debe existir al menos un administrador activo.');
            }
        }

        $usuario->update(['activo' => ! $usuario->activo]);

        Auditoria::registrar(
            'Administración',
            $usuario->activo ? 'ACTIVACION_USUARIO' : 'DESACTIVACION_USUARIO',
            'Usuario '.$usuario->email.' ('.$usuario->codigo_institucional.')'
                .($usuario->activo ? ' activado.' : ' desactivado.'),
            $actor->id_usuario
        );

        return redirect()
            ->route('admin.index')
            ->with('status', $usuario->activo
                ? 'Usuario activado correctamente.'
                : 'Usuario desactivado correctamente.');
    }
}
