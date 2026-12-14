<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nombre'))) {
            $this->merge(['nombre' => Str::squish($this->input('nombre'))]);
        }
    }

    public function rules(): array
    {
        return [
            'nombre' => [
                'required', 'string', 'max:60',
                // El nombre se repite solo entre empresas distintas.
                Rule::unique('categorias', 'nombre')
                    ->where('empresa_id', $this->attributes->get('empresa')->id)
                    ->ignore($this->route('categoria')),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.unique' => 'Ya existe una categoría con ese nombre.',
        ];
    }
}
