<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /** Intentos fallidos por minuto desde una misma conexión (la red del hotel se comparte). */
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
        ];
    }

    public function messages(): array
    {
        return [
            'usuario.required' => 'Escribe tu usuario.',
            'usuario.string' => 'El usuario no es válido.',
            'usuario.max' => 'El usuario es demasiado largo.',
            'password.required' => 'Escribe tu contraseña.',
            'password.string' => 'La contraseña no es válida.',
            'password.max' => 'La contraseña es demasiado larga.',
        ];
    }

    /** @throws ValidationException */
    public function autenticar(): void
    {
        $this->verificarBloqueo();

        $autenticado = Auth::attemptWhen(
            $this->only('usuario', 'password'),
            fn (User $usuario) => $usuario->puedeIngresar(),
            false, // sin «mantener sesión»: la sesión vence por inactividad (CLAUDE.md §6.11)
        );

        if (! $autenticado) {
            RateLimiter::hit($this->claveUsuario(), config('desayunos.acceso.bloqueo_minutos') * 60);
            RateLimiter::hit($this->claveIp());

            throw ValidationException::withMessages([
                'usuario' => 'Usuario o contraseña incorrectos.',
            ]);
        }

        RateLimiter::clear($this->claveUsuario());
    }

    /** Tras 5 claves erradas el usuario queda bloqueado, aunque la siguiente sea la correcta. */
    private function verificarBloqueo(): void
    {
        if (RateLimiter::tooManyAttempts($this->claveUsuario(), config('desayunos.acceso.intentos'))) {
            event(new Lockout($this));
            $minutos = max(1, (int) ceil(RateLimiter::availableIn($this->claveUsuario()) / 60));

            throw ValidationException::withMessages([
                'usuario' => "Este usuario está bloqueado por demasiados intentos fallidos. Espera {$minutos} minutos o pide ayuda al administrador.",
            ]);
        }

        if (RateLimiter::tooManyAttempts($this->claveIp(), self::INTENTOS_POR_IP)) {
            event(new Lockout($this));
            $segundos = RateLimiter::availableIn($this->claveIp());

            throw ValidationException::withMessages([
                'usuario' => "Demasiados intentos desde este equipo. Espera {$segundos} segundos y vuelve a probar.",
            ]);
        }
    }

    /** El bloqueo es por usuario, desde cualquier equipo. */
    public function claveUsuario(): string
    {
        return 'acceso:'.Str::transliterate(Str::lower($this->string('usuario')->trim()->value()));
    }

    private function claveIp(): string
    {
        return 'acceso-ip:'.$this->ip();
    }
}
