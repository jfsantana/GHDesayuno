<?php

namespace App\Http\Requests\Admin;

use App\Models\Hotel;
use App\Models\Producto;
use App\Models\TipoComida;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Tipo de comida (Fase 4.8). El código y la marca del régimen se fijan al crearlo; lo demás se edita.
 */
class TipoComidaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'codigo' => $this->has('codigo') ? mb_strtoupper(trim((string) $this->input('codigo'))) : null,
            'letra' => mb_strtoupper(trim((string) $this->input('letra'))),
            'singular' => mb_strtolower(trim((string) $this->input('singular'))),
            'plural' => mb_strtolower(trim((string) $this->input('plural'))),
            'regimen' => $this->filled('regimen') ? $this->input('regimen') : null,
        ]);
    }

    public function rules(): array
    {
        $tipo = $this->route('tipo');
        $hotel = Hotel::actual()?->id;
        $unico = fn (string $campo) => Rule::unique('tipos_comida', $campo)->where('hotel_id', $hotel)->ignore($tipo?->id);

        return [
            'codigo' => $tipo ? ['prohibited'] : ['required', 'regex:/^[A-Z][A-Z_]{2,19}$/', $unico('codigo')],
            'regimen' => $tipo ? ['prohibited'] : ['nullable', Rule::in(TipoComida::REGIMENES), $unico('regimen')],
            'nombre' => ['required', 'string', 'max:40'],
            'singular' => ['required', 'string', 'max:40'],
            'plural' => ['required', 'string', 'max:40'],
            'femenino' => ['nullable', 'boolean'],
            'letra' => ['required', 'regex:/^[A-Z]$/', $unico('letra')],
            'inicio' => ['required', 'date_format:H:i'],
            'cierre' => ['required', 'date_format:H:i'],
            'orden' => ['required', 'integer', 'min:1', 'max:99'],
            'activo' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'codigo.regex' => 'El código va en mayúsculas, sin espacios ni acentos, de 3 a 20 letras (ej. MERIENDA).',
            'codigo.unique' => 'Ya hay un tipo de comida con ese código.',
            'regimen.unique' => 'Esa marca del régimen ya la tiene otro tipo de comida.',
            'letra.regex' => 'La letra es una sola, de la A a la Z.',
            'letra.unique' => 'Otro tipo de comida ya usa esa letra en la planilla.',
            'codigo.prohibited' => 'El código no se cambia.',
            'regimen.prohibited' => 'La marca del régimen no se cambia.',
        ];
    }

    public function attributes(): array
    {
        return ['inicio' => 'hora de inicio', 'cierre' => 'hora de cierre', 'singular' => 'nombre en singular', 'plural' => 'nombre en plural'];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['inicio', 'cierre'])) {
                return;
            }

            if ($this->input('cierre') <= $this->input('inicio')) {
                $validator->errors()->add('cierre', 'La hora de cierre debe ser posterior a la de inicio.');
            }

            $tipo = $this->route('tipo');

            // No se desactiva un tipo con comidas a la venta: primero se quitan de la venta.
            if ($tipo && $tipo->activo && ! $this->boolean('activo')
                && Producto::vigentes()->where('hotel_id', $tipo->hotel_id)->where('tipo', $tipo->codigo)->where('activo', true)->exists()) {
                $validator->errors()->add('activo', 'Hay comidas de este tipo a la venta: quítalas de la venta en Administración → Comidas antes de desactivarlo.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function datos(): array
    {
        $datos = $this->safe()->only(['nombre', 'singular', 'plural', 'letra', 'inicio', 'cierre', 'orden']) + [
            'femenino' => $this->boolean('femenino'),
            'activo' => $this->boolean('activo'),
        ];

        if (! $this->route('tipo')) {
            $datos += ['codigo' => $this->validated('codigo'), 'regimen' => $this->validated('regimen')];
        }

        return $datos;
    }
}
