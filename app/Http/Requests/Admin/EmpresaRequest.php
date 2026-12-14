<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EmpresaRequest extends FormRequest
{
    public const LOGO_MAX_KB = 2048;

    public function authorize(): bool
    {
        // Un admin solo puede enviar cambios a su propia empresa.
        $empresa = $this->route('empresa');

        abort_if(
            $this->user()->rol !== 'superadmin' && (int) $empresa !== $this->user()->empresa_id,
            404,
        );

        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('slug')) {
            $this->merge(['slug' => Str::lower($this->string('slug')->value())]);
        }
    }

    public function rules(): array
    {
        $color = ['required', 'string', 'regex:/^#[0-9a-f]{6}\z/i'];

        $reglas = [
            'nombre' => ['required', 'string', 'max:255'],
            'color_primario' => $color,
            'color_secundario' => $color,
            'mensaje_ticket' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.self::LOGO_MAX_KB],
            'quitar_logo' => ['nullable', 'boolean'],
        ];

        // El identificador y el estado de la empresa solo los maneja el superadmin.
        if ($this->user()->rol === 'superadmin') {
            $reglas['slug'] = [
                'nullable', 'string', 'max:100', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*\z/',
                Rule::unique('empresas', 'slug')->ignore($this->route('empresa')),
            ];
            $reglas['activo'] = ['nullable', 'boolean'];
        }

        return $reglas;
    }

    public function messages(): array
    {
        return [
            'logo.uploaded' => 'No se pudo subir el logo. Verifica que pese como máximo 2 MB.',
            'logo.mimes' => 'El logo debe ser una imagen JPG, PNG o WEBP.',
            'logo.max' => 'El logo no puede pesar más de 2 MB.',
            'slug.regex' => 'El identificador solo admite letras minúsculas, números y guiones.',
        ];
    }
}
