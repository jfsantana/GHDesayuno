<?php

namespace App\Http\Requests\Admin;

use App\Models\Hotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class HotelRequest extends FormRequest
{
    public const LOGO_MAX_KB = 2048;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120'],
            'ciudad' => ['nullable', 'string', 'max:80'],
            'desayuno_inicio' => ['sometimes', 'required', 'date_format:H:i'],
            'desayuno_cierre' => ['sometimes', 'required', 'date_format:H:i'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.self::LOGO_MAX_KB],
            'quitar_logo' => ['nullable', 'boolean'],
            'correo_remitente' => ['nullable', 'email', 'max:255'],
            'nombre_remitente' => ['nullable', 'string', 'max:120'],
            'whatsapp_numero' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'whatsapp_plantilla' => ['nullable', 'string', 'max:120'],
            'mensaje_huesped' => ['nullable', 'string', 'max:1000'],
            'correo_alertas' => ['nullable', 'email', 'max:255'],
            'correo_gerente' => ['nullable', 'email', 'max:255'],
        ];
    }

    /** El cierre va después del inicio, también si solo se envía uno de los dos. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['desayuno_inicio', 'desayuno_cierre'])) {
                return;
            }

            $hotel = Hotel::actual();
            $inicio = $this->input('desayuno_inicio', $hotel?->desayuno_inicio);
            $cierre = $this->input('desayuno_cierre', $hotel?->desayuno_cierre);

            if ($inicio && $cierre && $cierre <= $inicio) {
                $validator->errors()->add('desayuno_cierre', 'La hora de cierre del desayuno debe ser posterior a la de inicio.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'logo.uploaded' => 'No se pudo subir el logo. Verifica que pese como máximo 2 MB.',
            'logo.mimes' => 'El logo debe ser una imagen JPG, PNG o WEBP.',
            'logo.max' => 'El logo no puede pesar más de 2 MB.',
            'whatsapp_numero.regex' => 'Escribe el número con código de país, solo dígitos. Ej. +58 412 0000000',
        ];
    }

    public function attributes(): array
    {
        return [
            'desayuno_inicio' => 'hora de inicio del desayuno',
            'desayuno_cierre' => 'hora de cierre del desayuno',
            'correo_remitente' => 'correo del remitente',
            'nombre_remitente' => 'nombre del remitente',
            'whatsapp_numero' => 'número de WhatsApp',
            'whatsapp_plantilla' => 'plantilla de WhatsApp',
            'mensaje_huesped' => 'mensaje al huésped',
            'correo_alertas' => 'correo de alertas',
            'correo_gerente' => 'correo del gerente',
        ];
    }
}
