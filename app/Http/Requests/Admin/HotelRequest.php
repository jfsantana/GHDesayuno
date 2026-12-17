<?php

namespace App\Http\Requests\Admin;

use App\Models\Hotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class HotelRequest extends FormRequest
{
    public const LOGO_MAX_KB = 2048;

    /** 2173 o 2173, 2529: códigos numéricos de artículo del ICG. */
    private const LISTA_CODIGOS = '/^\s*\d{1,10}(\s*,\s*\d{1,10})*\s*$/';

    /** CARGOCOMTC=T o CARGOCOMTC=T, OTRO=S: campo libre del ICG y valor que marca carta blanca. */
    private const LISTA_CAMPOS = '/^\s*[A-Za-z_][A-Za-z0-9_]{0,59}\s*=\s*[^,=\s]{1,20}(\s*,\s*[A-Za-z_][A-Za-z0-9_]{0,59}\s*=\s*[^,=\s]{1,20})*\s*$/';

    private const CAMPO_ICG = '/^[A-Za-z_][A-Za-z0-9_]{0,59}$/';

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
            'correo_financiero' => ['nullable', 'email', 'max:255'],
            'correos_aviso_semanal' => ['nullable', 'string', 'max:1000'],
            'articulos_desayuno' => ['sometimes', 'required', 'string', 'max:255', 'regex:'.self::LISTA_CODIGOS],
            'bebes_desayunan' => ['nullable', 'boolean'],
            'carta_blanca_campos' => ['nullable', 'string', 'max:255', 'regex:'.self::LISTA_CAMPOS],
            'carta_blanca_limite' => ['nullable', 'string', 'max:60', 'regex:'.self::CAMPO_ICG],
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
        }, function (Validator $validator) {
            // Cada correo adicional del aviso semanal debe tener formato válido (P4.1-08).
            foreach (Hotel::lista($this->input('correos_aviso_semanal')) as $correo) {
                if (filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
                    $validator->errors()->add('correos_aviso_semanal', "El correo «{$correo}» no es válido. Sepáralos con comas.");

                    return;
                }
            }
        }];
    }

    /** Las listas quedan guardadas con un formato único: "a@b.com, c@d.com" y "CAMPO=VALOR". */
    public function datosNormalizados(): array
    {
        $datos = $this->safe()->except(['logo', 'quitar_logo']);
        $unir = fn (array $valores) => $valores === [] ? null : implode(', ', $valores);

        if (array_key_exists('correos_aviso_semanal', $datos)) {
            $datos['correos_aviso_semanal'] = $unir(array_map('mb_strtolower', Hotel::lista($datos['correos_aviso_semanal'])));
        }

        if (array_key_exists('articulos_desayuno', $datos)) {
            $datos['articulos_desayuno'] = $unir(Hotel::lista($datos['articulos_desayuno']));
        }

        if (array_key_exists('carta_blanca_campos', $datos)) {
            $datos['carta_blanca_campos'] = $unir(array_map(function (string $par) {
                [$campo, $valor] = array_map('trim', explode('=', $par, 2));

                return mb_strtoupper($campo).'='.$valor;
            }, Hotel::lista($datos['carta_blanca_campos'])));
        }

        if (array_key_exists('carta_blanca_limite', $datos) && $datos['carta_blanca_limite'] !== null) {
            $datos['carta_blanca_limite'] = mb_strtoupper($datos['carta_blanca_limite']);
        }

        $datos['bebes_desayunan'] = $this->boolean('bebes_desayunan');

        return $datos;
    }

    public function messages(): array
    {
        return [
            'logo.uploaded' => 'No se pudo subir el logo. Verifica que pese como máximo 2 MB.',
            'logo.mimes' => 'El logo debe ser una imagen JPG, PNG o WEBP.',
            'logo.max' => 'El logo no puede pesar más de 2 MB.',
            'whatsapp_numero.regex' => 'Escribe el número con código de país, solo dígitos. Ej. +58 412 0000000',
            'articulos_desayuno.regex' => 'Escribe los códigos de artículo del ICG separados por comas. Ej. 2173, 2529',
            'carta_blanca_campos.regex' => 'Escribe campo=valor separados por comas. Ej. CARGOCOMTC=T',
            'carta_blanca_limite.regex' => 'Escribe solo el nombre del campo del ICG, sin espacios. Ej. LIMITE_CARTA',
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
            'correo_financiero' => 'correo del administrador financiero',
            'correos_aviso_semanal' => 'otros correos del aviso semanal',
            'articulos_desayuno' => 'artículos de desayuno adicional',
            'carta_blanca_campos' => 'campos de carta blanca',
            'carta_blanca_limite' => 'campo del límite de carta blanca',
        ];
    }
}
