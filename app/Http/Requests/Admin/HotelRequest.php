<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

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
