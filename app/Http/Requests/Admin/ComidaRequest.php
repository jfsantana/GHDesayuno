<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\NormalizaDecimales;
use App\Models\CostoRestaurante;
use App\Models\Hotel;
use App\Models\Producto;
use App\Models\TipoComida;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgIncompleto;
use App\Support\Icg\IcgNoDisponible;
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
            'tipo' => ['required', Rule::in(Producto::tipos())],
            'nombre' => ['required', 'string', 'max:120'],
            // Artículo del ICG de esta comida (V0.1 Fase 4.7): obligatorio, elegido de los del ICG, uno por comida.
            'codigo_icg' => ['required', 'string', 'max:9', 'regex:/^[0-9]{1,9}$/'],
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

    /** Descripción del artículo en el ICG, leída al validar (Fase 4.7). */
    private ?string $descripcionIcg = null;

    /**
     * - El artículo del ICG no se repite entre las comidas vigentes del hotel y tiene que existir en el ICG.
     *   Con el ICG caído no se crea la comida ni se cambia su artículo (Fase 4.7).
     * - El precio de venta no puede quedar por debajo del costo propio de algún restaurante.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $comida = $this->route('comida');

            if ($validator->errors()->any()) {
                return;
            }

            $codigoIcg = (string) $this->input('codigo_icg');
            $tipo = (string) $this->input('tipo');
            $actual = $comida ? Producto::findOrFail($comida) : null;
            $hotel = Hotel::actual();

            // Solo se venden comidas de un tipo activo (Fase 4.8: Administración → Tipos de comida).
            $tipoComida = TipoComida::de($tipo);

            if ($this->boolean('activo') && ! $tipoComida?->activo) {
                $validator->errors()->add('tipo', 'El tipo de comida '.Producto::etiquetaTipo($tipo).' está inactivo: actívalo en Administración → Tipos de comida.');

                return;
            }

            $otras = Producto::vigentes()->where('hotel_id', $hotel?->id)->where('codigo_icg', $codigoIcg)
                ->when($actual, fn ($q) => $q->where('codigo', '!=', $actual->codigo))->get();

            if ($mismoTipo = $otras->firstWhere('tipo', $tipo)) {
                $validator->errors()->add('codigo_icg', "El artículo {$codigoIcg} ya es de la comida \"{$mismoTipo->nombre}\": cada artículo del ICG va en una sola comida de cada tipo.");

                return;
            }

            $sinCambios = $actual && $actual->codigo_icg === $codigoIcg && $actual->tipo === $tipo && $otras->isEmpty();

            if ($sinCambios) {
                $this->descripcionIcg = $actual->descripcion_icg;
            } else {
                try {
                    $articulo = app(IcgGateway::class)->articulo($codigoIcg);
                } catch (IcgIncompleto $e) {
                    $validator->errors()->add('codigo_icg', $e->getMessage());

                    return;
                } catch (IcgNoDisponible) {
                    $validator->errors()->add('codigo_icg', 'El ICG no responde: no se puede crear la comida ni cambiar su artículo hasta que vuelva. Lo demás de una comida sí se puede editar.');

                    return;
                }

                if (! $articulo) {
                    $validator->errors()->add('codigo_icg', "El artículo {$codigoIcg} no existe en el ICG. Búscalo por su nombre y elígelo de la lista.");

                    return;
                }

                // Un régimen da una comida por cada marca que incluye; un tipo sin marca del régimen solo va con
                // artículos de consumo; un consumo va en una sola comida (Fase 4.8).
                if ($articulo->esRegimen && $tipoComida?->regimen === null) {
                    $validator->errors()->add('codigo_icg', "El artículo {$codigoIcg} es un régimen y el tipo ".Producto::etiquetaTipo($tipo).' no viene del régimen del ICG: elige un artículo de consumo.');

                    return;
                }

                if ($articulo->esRegimen && ! $articulo->incluye($tipoComida->regimen)) {
                    $validator->errors()->add('codigo_icg', "El régimen {$codigoIcg} ({$articulo->descripcion}) no incluye ".Producto::singular($tipo).' en el ICG.');

                    return;
                }

                if (! $articulo->esRegimen && $otras->isNotEmpty()) {
                    $validator->errors()->add('codigo_icg', "El artículo {$codigoIcg} ya es de la comida \"{$otras->first()->nombre}\": un artículo de consumo va en una sola comida.");

                    return;
                }

                $this->descripcionIcg = $articulo->descripcion;
            }

            if (! $comida) {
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
            'codigo_icg.required' => 'Elige el artículo del ICG de esta comida.',
            'codigo_icg.regex' => 'El artículo del ICG es un código numérico. Búscalo por su nombre y elígelo de la lista.',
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
        return [...$this->safe()->except('activo'), 'activo' => $this->boolean('activo'), 'descripcion_icg' => $this->descripcionIcg];
    }
}
