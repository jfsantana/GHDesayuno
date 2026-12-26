<?php

namespace App\Http\Requests\Admin;

use App\Models\Restaurante;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UsuarioRequest extends FormRequest
{
    public const MIN_CLAVE = 10;

    private ?User $editado = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $datos = [];

        if (is_string($this->input('usuario'))) {
            $datos['usuario'] = Str::lower(trim($this->input('usuario')));
        }

        // Nadie puede quitarse a sí mismo el rol ni desactivarse.
        if ($this->esPropio()) {
            $datos['rol'] = $this->editado()->rol;
            $datos['activo'] = true;
        }

        $this->merge($datos);
    }

    public function rules(): array
    {
        $editado = $this->editado();
        $esDeRestaurante = in_array($this->input('rol'), User::ROLES_RESTAURANTE, true);

        return [
            'name' => ['required', 'string', 'max:255'],
            'usuario' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users', 'usuario')->ignore($editado)],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($editado)],
            'rol' => ['required', Rule::in($this->esPropio() ? [$editado->rol] : User::rolesDelHotel())],
            'restaurante_id' => $esDeRestaurante
                ? ['required', 'integer', Rule::in($this->restaurantesPermitidos())]
                : ['prohibited'],
            'password' => [$editado ? 'nullable' : 'required', 'string', 'min:'.self::MIN_CLAVE, 'max:72', 'regex:/[A-Za-z]/', 'regex:/\d/'],
            'activo' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'usuario.regex' => 'El usuario solo admite letras sin acentos, números, punto, guion y guion bajo (sin espacios).',
            'rol.in' => 'Elige uno de los roles de la lista.',
            'restaurante_id.required' => 'Elige el restaurante de esta persona.',
            'restaurante_id.in' => 'Elige un restaurante activo de la lista.',
            'restaurante_id.prohibited' => 'Solo el cajero y el administrativo de restaurante llevan restaurante.',
            'password.required' => 'Escribe una contraseña.',
            'password.regex' => 'La contraseña debe combinar letras y números.',
            'password.min' => 'La contraseña debe tener al menos '.self::MIN_CLAVE.' caracteres.',
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nombre', 'password' => 'contraseña', 'restaurante_id' => 'restaurante'];
    }

    public function datos(): array
    {
        $datos = $this->validated();
        $datos['restaurante_id'] = $datos['restaurante_id'] ?? null;
        $datos['activo'] = $this->boolean('activo');

        // Campo vacío al editar: se conserva la clave actual.
        if (blank($datos['password'] ?? null)) {
            unset($datos['password']);
        }

        return $datos;
    }

    /** Usuario que se está editando. El de soporte no existe para el hotel (404). */
    private function editado(): ?User
    {
        if (! $this->route('usuario')) {
            return null;
        }

        return $this->editado ??= User::delHotel()->findOrFail($this->route('usuario'));
    }

    private function esPropio(): bool
    {
        return (bool) $this->editado()?->is($this->user());
    }

    /** Restaurantes activos, más el que la persona ya tenía asignado. */
    private function restaurantesPermitidos(): array
    {
        return Restaurante::where('activo', true)->pluck('id')
            ->push($this->editado()?->restaurante_id)
            ->filter()
            ->all();
    }
}
