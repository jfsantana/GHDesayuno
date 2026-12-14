<?php

namespace App\Support;

use App\Exceptions\OperacionRechazada;
use App\Models\Empresa;
use App\Models\Evento;
use App\Models\Tarjeta;
use Closure;

/**
 * Comprobaciones comunes de Caja y Puestos antes de operar con una tarjeta.
 */
final class ReglasTarjeta
{
    /**
     * Tarjeta de la empresa. Una de otra empresa se trata igual que una inexistente.
     * Con `$bloquear` se pone en fila a quien quiera modificarla a la vez (usar dentro de una transacción).
     */
    public static function buscar(Empresa $empresa, string $codigo, bool $bloquear = false): Tarjeta
    {
        $tarjeta = Tarjeta::whereKey($codigo)->when($bloquear, fn ($consulta) => $consulta->lockForUpdate())->first();

        if (! $tarjeta || $tarjeta->evento->empresa_id !== $empresa->id) {
            throw new OperacionRechazada('no_existe', "No existe una tarjeta con el código {$codigo}.");
        }

        return $tarjeta;
    }

    /**
     * La tarjeta debe pertenecer al evento activo, y ni su evento ni el activo pueden haber vencido.
     *
     * @param  ?Closure(): array  $datos  Información extra para acompañar el rechazo.
     */
    public static function exigirEventoVigente(Empresa $empresa, Tarjeta $tarjeta, ?Closure $datos = null): Evento
    {
        $extra = fn () => $datos ? $datos() : [];

        if ($tarjeta->evento->estaVencido()) {
            throw new OperacionRechazada('vencido', Evento::MENSAJE_VENCIDO, $extra());
        }

        $activo = $empresa->eventoActivo()->first();

        if (! $activo) {
            throw new OperacionRechazada('sin_evento', 'No hay un evento activo.', $extra());
        }

        if ($activo->estaVencido()) {
            throw new OperacionRechazada('vencido', Evento::MENSAJE_VENCIDO, $extra());
        }

        if ($tarjeta->evento_id !== $activo->id) {
            throw new OperacionRechazada('otro_evento', "Esta tarjeta es del evento «{$tarjeta->evento->nombre}» y no sirve en el evento activo.");
        }

        return $activo;
    }
}
