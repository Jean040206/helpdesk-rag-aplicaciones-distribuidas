<?php

namespace App\Http\Requests;

use App\Models\Usuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'codigo_institucional' => strtoupper(trim((string) $this->input('codigo_institucional'))),
            'nombre_completo' => trim((string) $this->input('nombre_completo')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'dependencia_oficina' => trim((string) $this->input('dependencia_oficina')),
            'especialidad_ti' => trim((string) $this->input('especialidad_ti')) ?: null,
        ]);
    }

    public function rules(): array
    {
        $usuario = $this->route('usuario');
        $idUsuario = $usuario instanceof Usuario
            ? $usuario->id_usuario
            : ($usuario !== null ? (int) $usuario : null);

        return [
            'id_rol' => ['required', 'integer', 'exists:roles,id_rol'],
            'codigo_institucional' => [
                'required',
                'string',
                'max:20',
                Rule::unique('usuarios', 'codigo_institucional')->ignore($idUsuario, 'id_usuario'),
            ],
            'nombre_completo' => ['required', 'string', 'min:3', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:120',
                Rule::unique('usuarios', 'email')->ignore($idUsuario, 'id_usuario'),
            ],
            'dependencia_oficina' => ['required', 'string', 'max:100'],
            'especialidad_ti' => ['nullable', 'string', 'max:100'],
            'password' => [$idUsuario ? 'nullable' : 'required', 'string', 'min:8', 'max:100', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_rol.required' => 'Seleccione un rol.',
            'id_rol.exists' => 'El rol seleccionado no es válido.',
            'codigo_institucional.required' => 'Ingrese el código institucional.',
            'codigo_institucional.max' => 'El código institucional no puede superar los 20 caracteres.',
            'codigo_institucional.unique' => 'Ya existe un usuario con ese código institucional.',
            'nombre_completo.required' => 'Ingrese el nombre completo.',
            'nombre_completo.min' => 'El nombre completo debe tener al menos 3 caracteres.',
            'nombre_completo.max' => 'El nombre completo no puede superar los 120 caracteres.',
            'email.required' => 'Ingrese el correo electrónico.',
            'email.email' => 'Ingrese un correo electrónico válido.',
            'email.max' => 'El correo no puede superar los 120 caracteres.',
            'email.unique' => 'Ya existe un usuario con ese correo electrónico.',
            'dependencia_oficina.required' => 'Ingrese la dependencia u oficina.',
            'dependencia_oficina.max' => 'La dependencia u oficina no puede superar los 100 caracteres.',
            'especialidad_ti.max' => 'La especialidad TI no puede superar los 100 caracteres.',
            'password.required' => 'Ingrese una contraseña inicial.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.max' => 'La contraseña no puede superar los 100 caracteres.',
            'password.confirmed' => 'La confirmación de contraseña no coincide.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id_rol' => 'rol',
            'codigo_institucional' => 'código institucional',
            'nombre_completo' => 'nombre completo',
            'email' => 'correo electrónico',
            'dependencia_oficina' => 'dependencia u oficina',
            'especialidad_ti' => 'especialidad TI',
            'password' => 'contraseña',
        ];
    }
}
