<?php

namespace App\Http\Requests;

use App\Models\Pago;
use App\Models\Tarjeta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcesarVentaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Llega la URL completa del QR o el código escrito a mano.
        if (is_string($this->input('codigo'))) {
            $this->merge(['codigo' => Tarjeta::extraerCodigo($this->input('codigo')) ?? '']);
        }
    }

    public function rules(): array
    {
        return [
            'operacion' => ['required', 'string', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.producto_id' => ['required', 'integer', 'distinct'],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:999'],
            'total' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'tasa' => ['required', 'numeric'],
            'nombre_cliente' => ['nullable', 'string', 'max:255'],
            'metodo_pago' => ['required', Rule::in(array_keys(Pago::METODOS))],
            'referencia' => ['nullable', 'string', 'max:100'],
            'codigo' => ['required', 'string'],
            'confirmar_recarga' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Agrega al menos un producto al pedido.',
            'items.*.cantidad.max' => 'La cantidad de un producto no puede pasar de 999.',
            'metodo_pago.required' => 'Elige cómo pagó el cliente.',
            'codigo.required' => 'Ese no es un código de tarjeta válido. Revisa los 6 caracteres.',
        ];
    }

    public function datos(): array
    {
        return [
            'nombre_cliente' => null,
            'referencia' => null,
            ...$this->validated(),
            'confirmar_recarga' => $this->boolean('confirmar_recarga'),
        ];
    }
}
