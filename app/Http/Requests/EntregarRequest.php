<?php

namespace App\Http\Requests;

use App\Models\Tarjeta;
use Illuminate\Foundation\Http\FormRequest;

class EntregarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('codigo'))) {
            $this->merge(['codigo' => Tarjeta::extraerCodigo($this->input('codigo')) ?? '']);
        }
    }

    public function rules(): array
    {
        return [
            'operacion' => ['required', 'string', 'uuid'],
            'codigo' => ['required', 'string'],
            'item_id' => ['required', 'integer'],
            'cantidad' => ['required', 'integer', 'min:1', 'max:999'],
            // Solo lo usan admin y superadmin; un voluntario siempre opera su propio puesto.
            'puesto_id' => ['nullable', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'codigo.required' => 'Ese no es un código de tarjeta válido. Revisa los 6 caracteres.',
            'cantidad.min' => 'Entrega al menos 1.',
        ];
    }
}
