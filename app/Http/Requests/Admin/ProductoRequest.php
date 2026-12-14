<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\NormalizaDecimales;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductoRequest extends FormRequest
{
    use NormalizaDecimales;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizarDecimal('precio');
    }

    public function rules(): array
    {
        $empresa = $this->attributes->get('empresa');
        $evento = $empresa->eventoActivo;

        return [
            'nombre' => ['required', 'string', 'max:255'],
            // Opcional, y solo categorías de la propia empresa.
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')->where('empresa_id', $empresa->id)],
            // El puesto debe pertenecer al evento activo de la empresa.
            'puesto_id' => ['required', 'integer', Rule::exists('puestos', 'id')->where('evento_id', $evento?->id)],
            'precio' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'activo' => ['nullable', 'boolean'],
        ];
    }

    public function datos(): array
    {
        return [...$this->validated(), 'activo' => $this->boolean('activo')];
    }
}
