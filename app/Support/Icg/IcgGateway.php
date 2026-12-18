<?php

namespace App\Support\Icg;

use Carbon\CarbonImmutable;

/**
 * Única puerta al ICG (docs/ICG.md). En pruebas se usa IcgFalso: nunca el ICG real.
 * Toda falla de conexión lanza IcgNoDisponible.
 */
interface IcgGateway
{
    /** Reserva por su número del ICG (IDRESERVA); null si no existe. */
    public function buscarReserva(string $numero): ?ReservaIcg;

    /** Datos de contacto de la reserva; null si no existe. */
    public function contacto(string $numero): ?ContactoIcg;

    /**
     * Corrige teléfono y/o correo de la reserva en el ICG. Null no cambia el campo.
     * Devuelve los valores anteriores.
     */
    public function actualizarContacto(string $numero, ?string $telefono, ?string $correo): ContactoAnterior;

    /**
     * Estado actual de varias reservas. Las que no existen no vienen.
     *
     * @param  list<string>  $numeros
     * @return array<string, ReservaIcg>
     */
    public function estados(array $numeros): array;

    /**
     * Tasa del dólar en Bs de COTIZACIONES: la de ese día o, si todavía no está, la última anterior.
     * Null si no hay ninguna (DECISIONES §2.20).
     *
     * @return array{fecha: CarbonImmutable, tasa: string}|null
     */
    public function tasa(CarbonImmutable $fecha): ?array;

    /**
     * Noches de cada habitación de la reserva (V0.1 Fase 4.2), sin las anuladas. Vacío si no existe.
     *
     * @return list<NocheIcg>
     */
    public function noches(string $numero): array;

    /**
     * Cargos de desayuno adicional de la reserva con alguno de esos artículos.
     *
     * @param  list<string>  $articulos
     * @return list<AdicionalIcg>
     */
    public function adicionales(string $numero, array $articulos): array;

    /**
     * Ocupantes de cada habitación de la reserva.
     *
     * @return list<OcupanteIcg>
     */
    public function ocupantes(string $numero): array;

    /**
     * Campos personalizados de la reserva (RESERVACAMPOSLIBRES), campo en mayúsculas => valor.
     *
     * @return array<string, string|null>
     */
    public function camposLibres(string $numero): array;

    /**
     * Reservas con salida desde $salidaDesde. Sin $desde: las no anuladas (primera carga).
     * Con $desde: las modificadas desde esa hora, incluida.
     *
     * @return list<array{numero: string, modificado: CarbonImmutable|null}>
     */
    public function modificadas(?CarbonImmutable $desde, CarbonImmutable $salidaDesde): array;

    /**
     * Toma y borra de la cola del ICG hasta $maximo reservas modificadas (aviso inmediato, 04_cola.sql).
     *
     * @return list<string>
     */
    public function tomarCola(int $maximo = 200): array;

    /**
     * Corrige teléfono y/o correo de un ocupante en el ICG (V0.1 R16). Null no cambia el campo.
     * Devuelve los valores anteriores. Lanza ReservaInexistente si el ocupante no existe.
     */
    public function actualizarOcupante(string $numero, int $linea, int $orden, ?string $telefono, ?string $correo): ContactoAnterior;

    /**
     * Artículos del ICG cuyo código o descripción contiene $buscar (como mucho 30), regímenes primero (Fase 4.7).
     *
     * @return list<ArticuloIcg>
     */
    public function articulos(string $buscar): array;

    /** Un artículo exacto del ICG; null si no existe (Fase 4.7). */
    public function articulo(string $codigo): ?ArticuloIcg;

    /** Si el ICG responde ahora (V0.1 R24: la contingencia solo se crea con el ICG caído). */
    public function responde(): bool;
}
