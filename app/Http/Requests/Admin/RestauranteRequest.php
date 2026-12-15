<?php

namespace App\Http\Requests\Admin;

use App\Models\Hotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RestauranteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('rif'))) {
            $this->merge(['rif' => Str::upper(str_replace(' ', '', $this->input('rif')))]);
        }
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120',
                Rule::unique('restaurantes', 'nombre')->where('hotel_id', Hotel::actual()?->id)->ignore($this->route('restaurante'))],
            'empresa' => ['required', 'string', 'max:150'],
            'rif' => ['required', 'string', 'max:20', 'regex:/^[VEJPG]-?\d{6,9}-?\d$/'],
            'email' => ['required', 'email', 'max:255'],
            'activo' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.unique' => 'Ya hay un restaurante con ese nombre.',
            'empresa.required' => 'Escribe la razón social de la empresa que opera el restaurante.',
            'rif.required' => 'Escribe el RIF de la empresa.',
            'rif.regex' => 'El RIF no es válido. Ej. J-12345678-9',
            'email.required' => 'Escribe el correo del restaurante.',
        ];
    }

    public function attributes(): array
    {
        return ['empresa' => 'empresa', 'rif' => 'RIF', 'email' => 'correo'];
    }

    public function datos(): array
    {
        return [...$this->safe()->except('activo'), 'activo' => $this->boolean('activo')];
    }
}
