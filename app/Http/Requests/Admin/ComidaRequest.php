<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\NormalizaDecimales;
use App\Models\CostoRestaurante;
use App\Models\Hotel;
use App\Models\Producto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ComidaRequest extends FormRequest
{
    use NormalizaDecimales;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizarDecimal('precio_venta_usd');
        $this->normalizarDecimal('costo_base_usd');

        if (is_string($this->input('codigo'))) {
            $this->merge(['codigo' => Str::upper(trim($this->input('codigo')))]);
        }
    }

    public function rules(): array
    {
        $reglas = [
            'tipo' => ['required', Rule::in(Producto::TIPOS)],
            'nombre' => ['required', 'string', 'max:120'],
            // Artículo del ICG de esta comida (V0.1 R6): prepara otros artículos además del desayuno.
            'codigo_icg' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]{1,20}$/'],
            'precio_venta_usd' => ['required', 'numeric', 'min:0.01', 'max:99999', 'decimal:0,2'],
            'costo_base_usd' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'lte:precio_venta_usd'],
            'activo' => ['nullable', 'boolean'],
        ];

        // El código se fija al crear: identifica la comida en todas sus versiones.
        if (! $this->route('comida')) {
            $reglas['codigo'] = ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]{2,20}$/',
                Rule::unique('productos', 'codigo')->where('hotel_id', Hotel::actual()?->id)];
        }

        return $reglas;
    }

    /** El precio de venta no puede quedar por debajo del costo propio de algún restaurante. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $comida = $this->route('comida');

            if (! $comida || $validator->errors()->any()) {
                return;
            }

            $mayor = CostoRestaurante::where('producto_codigo', Producto::findOrFail($comida)->codigo)
                ->whereNull('cerrado_en')
                ->max('costo_usd');

            if ($mayor !== null && bccomp((string) $mayor, (string) $this->input('precio_venta_usd'), 2) > 0) {
                $validator->errors()->add('precio_venta_usd', "Un restaurante tiene un costo propio de {$mayor} USD para esta comida: el precio de venta no puede ser menor. Ajusta primero ese costo.");
            }
        }];
    }

    public function messages(): array
    {
        return [
            'codigo.unique' => 'Ya existe una comida con ese código.',
            'codigo_icg.regex' => 'El artículo del ICG es un código numérico. Ej. 2173',
            'codigo.regex' => 'El código solo admite letras sin acentos, números y guiones (de 2 a 20). Ej. DES-AME',
            'precio_venta_usd.required' => 'Escribe el precio de venta.',
            'precio_venta_usd.min' => 'El precio de venta debe ser mayor que cero.',
            'costo_base_usd.required' => 'Escribe el costo base que se le paga al restaurante.',
            'costo_base_usd.lte' => 'El costo base no puede ser mayor que el precio de venta.',
            'costo_base_usd.min' => 'El costo base no puede ser negativo.',
        ];
    }

    public function attributes(): array
    {
        return ['precio_venta_usd' => 'precio de venta', 'costo_base_usd' => 'costo base', 'codigo' => 'código', 'codigo_icg' => 'artículo del ICG'];
    }

    public function datos(): array
    {
        return [...$this->safe()->except('activo'), 'activo' => $this->boolean('activo')];
    }
}
