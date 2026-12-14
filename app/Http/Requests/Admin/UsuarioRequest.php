<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UsuarioRequest extends FormRequest
{
    public const MIN_CLAVE_ADMIN = 8;

    public const MIN_PIN = 4;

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
        $esAdmin = $this->input('rol') === 'admin';
        // Se exige clave al crear y al convertir a alguien en administrador (un PIN corto no basta).
        $claveObligatoria = ! $editado || ($esAdmin && $editado->rol !== 'admin');

        return [
            'name' => ['required', 'string', 'max:255'],
            'usuario' => ['required', 'string', 'max:50', 'alpha_dash:ascii', Rule::unique('users', 'usuario')->ignore($editado)],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($editado)],
            'rol' => ['required', Rule::in(['admin', 'caja', 'puesto'])],
            'puesto_id' => [
                Rule::excludeIf($this->input('rol') !== 'puesto'),
                'required', 'integer', Rule::in($this->puestosPermitidos()),
            ],
            'password' => [
                $claveObligatoria ? 'required' : 'nullable',
                'string', 'min:'.($esAdmin ? self::MIN_CLAVE_ADMIN : self::MIN_PIN), 'max:72',
            ],
            'activo' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'puesto_id.required' => 'Elige el puesto donde va a despachar esta persona.',
            'puesto_id.in' => 'Elige un puesto del evento activo.',
            'password.required' => 'Escribe una contraseña o PIN.',
        ];
    }

    public function datos(): array
    {
        $datos = $this->validated();
        $datos['puesto_id'] = $datos['puesto_id'] ?? null;
        $datos['activo'] = $this->boolean('activo');

        // Campo vacío al editar: se conserva la clave actual.
        if (blank($datos['password'] ?? null)) {
            unset($datos['password']);
        }

        return $datos;
    }

    /** Usuario que se está editando. Uno ajeno a la empresa no existe (404). */
    private function editado(): ?User
    {
        if (! $this->route('usuario')) {
            return null;
        }

        return $this->editado ??= $this->attributes->get('empresa')->usuarios()
            ->whereIn('rol', ['admin', 'caja', 'puesto'])
            ->findOrFail($this->route('usuario'));
    }

    private function esPropio(): bool
    {
        return (bool) $this->editado()?->is($this->user());
    }

    /** Puestos activos del evento activo, más el que la persona ya tenía asignado. */
    private function puestosPermitidos(): array
    {
        $evento = $this->attributes->get('empresa')->eventoActivo;

        return collect($evento?->puestos()->where('activo', true)->pluck('id'))
            ->push($this->editado()?->puesto_id)
            ->filter()
            ->all();
    }
}
