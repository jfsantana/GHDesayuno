<?php

namespace App\Support\Icg;

/**
 * Contacto de la reserva (DECISIONES §2.14). Para cada canal se toma el primer dato válido:
 * 1) el de la reserva, 2) el del ocupante principal. Si no hay, recepción lo escribe.
 */
final class ContactoIcg
{
    public function __construct(
        public readonly string $numero,
        public readonly ?string $titular,
        public readonly ?string $telefonoReserva,
        public readonly ?string $correoReserva,
        public readonly ?string $telefonoOcupante = null,
        public readonly ?string $correoOcupante = null,
    ) {}

    public function telefono(): ?string
    {
        foreach ([$this->telefonoReserva, $this->telefonoOcupante] as $telefono) {
            if (self::telefonoValido($telefono)) {
                return self::limpiarTelefono($telefono);
            }
        }

        return null;
    }

    public function correo(): ?string
    {
        foreach ([$this->correoReserva, $this->correoOcupante] as $correo) {
            if (self::correoValido($correo)) {
                return mb_strtolower(trim($correo));
            }
        }

        return null;
    }

    /** De dónde salió el dato de cada canal: reserva, ocupante o null (lo escribe recepción). */
    public function origen(string $canal): ?string
    {
        [$reserva, $ocupante, $valido] = $canal === 'telefono'
            ? [$this->telefonoReserva, $this->telefonoOcupante, self::telefonoValido(...)]
            : [$this->correoReserva, $this->correoOcupante, self::correoValido(...)];

        return match (true) {
            $valido($reserva) => 'reserva',
            $valido($ocupante) => 'ocupante',
            default => null,
        };
    }

    /** @return list<string> canales sin dato válido */
    public function faltantes(): array
    {
        return array_values(array_filter([
            $this->telefono() === null ? 'telefono' : null,
            $this->correo() === null ? 'correo' : null,
        ]));
    }

    public static function correoValido(?string $correo): bool
    {
        return $correo !== null && filter_var(trim($correo), FILTER_VALIDATE_EMAIL) !== false;
    }

    /** Al menos 7 dígitos y solo dígitos, espacios, guiones, paréntesis o un + inicial. */
    public static function telefonoValido(?string $telefono): bool
    {
        if ($telefono === null || ! preg_match('/^\+?[\d\s\-()]+$/', trim($telefono))) {
            return false;
        }

        return strlen(preg_replace('/\D/', '', $telefono)) >= 7;
    }

    public static function limpiarTelefono(string $telefono): string
    {
        $telefono = trim($telefono);

        return (str_starts_with($telefono, '+') ? '+' : '').preg_replace('/\D/', '', $telefono);
    }
}
