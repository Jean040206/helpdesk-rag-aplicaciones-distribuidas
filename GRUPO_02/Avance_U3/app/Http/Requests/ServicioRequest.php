<?php

namespace App\Http\Requests;

use App\Models\Servicio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServicioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'codigo_servicio' => strtoupper(trim((string) $this->input('codigo_servicio'))),
            'nombre' => trim((string) $this->input('nombre')),
            'descripcion' => trim((string) $this->input('descripcion')),
            'activo' => $this->boolean('activo'),
        ]);
    }

    public function rules(): array
    {
        $servicio = $this->route('servicio');
        $idServicio = $servicio instanceof Servicio
            ? $servicio->id_servicio
            : ($servicio !== null ? (int) $servicio : null);

        return [
            'codigo_servicio' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z0-9-]+$/',
                Rule::unique('servicios', 'codigo_servicio')->ignore($idServicio, 'id_servicio'),
            ],
            'nombre' => [
                'required',
                'string',
                'max:100',
                Rule::unique('servicios', 'nombre')->ignore($idServicio, 'id_servicio'),
            ],
            'descripcion' => ['required', 'string', 'max:255'],
            'activo' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'codigo_servicio.required' => 'Ingrese el código del servicio.',
            'codigo_servicio.max' => 'El código no puede superar los 20 caracteres.',
            'codigo_servicio.regex' => 'El código solo admite letras mayúsculas, números y guiones.',
            'codigo_servicio.unique' => 'Ya existe un servicio con ese código.',
            'nombre.required' => 'Ingrese el nombre del servicio.',
            'nombre.max' => 'El nombre no puede superar los 100 caracteres.',
            'nombre.unique' => 'Ya existe un servicio con ese nombre.',
            'descripcion.required' => 'Ingrese una descripción del servicio.',
            'descripcion.max' => 'La descripción no puede superar los 255 caracteres.',
        ];
    }

    public function attributes(): array
    {
        return [
            'codigo_servicio' => 'código del servicio',
            'nombre' => 'nombre del servicio',
            'descripcion' => 'descripción',
        ];
    }
}
