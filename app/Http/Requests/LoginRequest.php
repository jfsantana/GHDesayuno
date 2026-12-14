<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /** Intentos fallidos por minuto para un mismo usuario desde una misma conexión. */
    private const INTENTOS_POR_USUARIO = 5;

    /** Intentos fallidos por minuto desde una misma conexión (el Wi-Fi del evento se comparte). */
    private const INTENTOS_POR_IP = 30;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'usuario' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
            'recordar' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'usuario.required' => 'Escribe tu usuario.',
            'usuario.string' => 'El usuario no es válido.',
            'usuario.max' => 'El usuario es demasiado largo.',
            'password.required' => 'Escribe tu contraseña o PIN.',
            'password.string' => 'La contraseña o PIN no es válido.',
            'password.max' => 'La contraseña o PIN es demasiado largo.',
        ];
    }

    /** @throws ValidationException */
    public function autenticar(): void
    {
        $this->verificarLimite();

        $autenticado = Auth::attemptWhen(
            $this->only('usuario', 'password'),
            fn (User $usuario) => $usuario->puedeIngresar(),
            $this->boolean('recordar'),
        );

        if (! $autenticado) {
            RateLimiter::hit($this->claveUsuario());
            RateLimiter::hit($this->claveIp());

            throw ValidationException::withMessages([
                'usuario' => 'Usuario o contraseña/PIN incorrectos.',
            ]);
        }

        RateLimiter::clear($this->claveUsuario());
    }

    private function verificarLimite(): void
    {
        $limites = [
            $this->claveUsuario() => self::INTENTOS_POR_USUARIO,
            $this->claveIp() => self::INTENTOS_POR_IP,
        ];

        foreach ($limites as $clave => $maximo) {
            if (RateLimiter::tooManyAttempts($clave, $maximo)) {
                $segundos = RateLimiter::availableIn($clave);

                throw ValidationException::withMessages([
                    'usuario' => "Demasiados intentos. Espera {$segundos} segundos y vuelve a probar.",
                ]);
            }
        }
    }

    private function claveUsuario(): string
    {
        return 'acceso:'.Str::transliterate(Str::lower($this->string('usuario')->value())).'|'.$this->ip();
    }

    private function claveIp(): string
    {
        return 'acceso-ip:'.$this->ip();
    }
}
