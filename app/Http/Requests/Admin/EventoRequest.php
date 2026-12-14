<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\NormalizaDecimales;
use Illuminate\Foundation\Http\FormRequest;

class EventoRequest extends FormRequest
{
    use NormalizaDecimales;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizarDecimal('tasa_cambio');
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'fecha_evento' => ['required', 'date_format:Y-m-d'],
            // Formato de <input type="datetime-local">. No puede vencer antes del día del evento.
            'fecha_vencimiento' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s', 'after_or_equal:fecha_evento'],
            'tasa_cambio' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha_vencimiento.date_format' => 'Escribe una fecha y hora de vencimiento válidas.',
            'fecha_vencimiento.after_or_equal' => 'El vencimiento no puede ser anterior al día del evento.',
        ];
    }

    /** La tasa es opcional: vacía equivale a 1 (sin conversión). */
    public function validated($key = null, $default = null): mixed
    {
        $datos = parent::validated();
        $datos['tasa_cambio'] ??= 1;

        return data_get($datos, $key, $default);
    }
}
