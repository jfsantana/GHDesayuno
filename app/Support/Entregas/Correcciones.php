<?php

namespace App\Support\Entregas;

use App\Models\CierrePago;
use App\Models\Consumo;
use App\Models\CorreccionConsumo;
use App\Models\Producto;
use App\Models\Tarjeta;
use App\Models\TarjetaLinea;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use App\Support\Tarjetas\ComidasDeEntrega;
use App\Support\Tarjetas\CupoHabitacion;
use App\Support\Tarjetas\NoSePuedeEmitir;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Corrección de entregas por el administrativo del restaurante (Fase 4.8): el restaurante marcó una comida de más
 * o la equivocada. Puede anularla o cambiarla a otra comida que el ticket tenía disponible ese día. Sin aprobación
 * del hotel, pero queda en la auditoría y en el tablero del hotel. Solo lo de su restaurante, dentro de las
 * 48 horas y si el día no está pagado.
 */
class Correcciones
{
    public const PLAZO_HORAS = 48;

    public const ANULAR = 'ANULAR';

    /** Las entregas de su restaurante que todavía se pueden corregir, la más reciente primero. */
    public static function corregibles(int $restauranteId): Builder
    {
        return Consumo::query()
            ->where('restaurante_id', $restauranteId)
            ->where('estado_aprobacion', Consumo::APROBADO)
            ->whereNull('cierre_pago_id')
            ->where('entregado_en', '>=', now()->subHours(self::PLAZO_HORAS))
            ->latest('entregado_en')->latest('id');
    }

    /**
     * Comidas a las que se puede cambiar esa entrega: otro tipo de comida que el ticket tenía disponible ese día.
     *
     * @return array<string, string> tipo => "Almuerzo (Almuerzo PC)"
     */
    public function opciones(Consumo $consumo): array
    {
        $consumo->loadMissing('linea.tarjeta', 'producto');
        $tarjeta = $consumo->linea?->tarjeta;

        if (! $tarjeta || $tarjeta->esManual()) {
            return [];
        }

        $dia = CarbonImmutable::parse($consumo->entregado_en->toDateString());
        $opciones = [];

        foreach (CupoHabitacion::tiposDe($tarjeta) as $tipo) {
            if ($tipo === $consumo->producto?->tipo || CupoHabitacion::de($tarjeta, $tipo)->quedan($dia) === 0) {
                continue;
            }

            $linea = ComidasDeEntrega::lineas($tarjeta, $dia, 1, $tipo)[0] ?? null;

            if ($linea) {
                $opciones[$tipo] = Producto::etiquetaTipo($tipo).' ('.$linea->producto->nombre.')';
            }
        }

        return $opciones;
    }

    /**
     * Anula la entrega ($destino = ANULAR) o la cambia a la comida de ese tipo.
     *
     * @throws NoSePuedeEmitir
     */
    public function corregir(Consumo $consumo, string $destino, string $motivo, User $usuario): CorreccionConsumo
    {
        return DB::transaction(function () use ($consumo, $destino, $motivo, $usuario) {
            $consumo = Consumo::with('linea', 'producto')->whereKey($consumo->id)->lockForUpdate()->firstOrFail();
            // La tarjeta bloqueada, como en la caja: nadie entrega de esa tarjeta mientras se corrige.
            $tarjeta = Tarjeta::with('lineas.producto')->whereKey($consumo->linea->tarjeta_id)->lockForUpdate()->firstOrFail();

            $this->validar($consumo, $usuario);

            $antes = ['producto_id' => $consumo->producto_id, 'producto' => $consumo->producto?->nombre, 'costo_usd' => $consumo->costo_usd, 'estado' => $consumo->estado_aprobacion];

            if ($destino === self::ANULAR) {
                $consumo->update(['estado_aprobacion' => Consumo::ANULADO]);
                TarjetaLinea::whereKey($consumo->tarjeta_linea_id)->decrement('consumidos');
                $despues = null;
            } else {
                if (! array_key_exists($destino, $this->opciones($consumo))) {
                    throw new NoSePuedeEmitir('Ese día el ticket no tenía disponible esa comida: solo se puede cambiar a una comida que le quedaba.');
                }

                $dia = CarbonImmutable::parse($consumo->entregado_en->toDateString());
                $linea = ComidasDeEntrega::lineas($tarjeta, $dia, 1, $destino)[0];
                $restaurante = $consumo->restaurante;

                TarjetaLinea::whereKey($consumo->tarjeta_linea_id)->decrement('consumidos');
                $consumo->update([
                    'tarjeta_linea_id' => $linea->id, 'producto_id' => $linea->producto_id,
                    'precio_venta_usd' => $linea->precio_venta_usd, 'costo_usd' => $restaurante->costoDe($linea->producto),
                ]);
                $linea->increment('consumidos');
                $despues = $consumo->fresh('producto');
            }

            $correccion = CorreccionConsumo::create([
                'consumo_id' => $consumo->id, 'restaurante_id' => $consumo->restaurante_id,
                'accion' => $destino === self::ANULAR ? CorreccionConsumo::ANULAR : CorreccionConsumo::CAMBIAR,
                'producto_antes_id' => $antes['producto_id'], 'producto_despues_id' => $despues?->producto_id,
                'costo_antes_usd' => $antes['costo_usd'], 'costo_despues_usd' => $despues?->costo_usd ?? 0,
                'motivo' => trim($motivo), 'usuario_id' => $usuario->id,
            ]);

            Auditor::registrar('CONSUMO_CORREGIDO', $consumo, antes: $antes, despues: [
                'accion' => $correccion->accion, 'codigo' => $tarjeta->codigo,
                'producto_id' => $despues?->producto_id, 'producto' => $despues?->producto?->nombre, 'costo_usd' => $despues?->costo_usd,
                'motivo' => $correccion->motivo,
            ], usuarioId: $usuario->id);

            return $correccion;
        });
    }

    /** @throws NoSePuedeEmitir */
    private function validar(Consumo $consumo, User $usuario): void
    {
        if ($consumo->restaurante_id !== $usuario->restaurante_id) {
            throw new NoSePuedeEmitir('Esa entrega no es de tu restaurante.');
        }

        if ($consumo->estado_aprobacion !== Consumo::APROBADO) {
            throw new NoSePuedeEmitir($consumo->estado_aprobacion === Consumo::ANULADO ? 'Esa entrega ya está anulada.' : 'Esa entrega no se puede corregir.');
        }

        if ($consumo->entregado_en->lt(now()->subHours(self::PLAZO_HORAS))) {
            throw new NoSePuedeEmitir('Pasaron más de 48 horas desde la entrega: ya no se puede corregir.');
        }

        if ($consumo->cierre_pago_id !== null || CierrePago::diaPagado($consumo->restaurante_id, $consumo->entregado_en->toDateString())) {
            throw new NoSePuedeEmitir('Ese día ya está pagado: no se puede corregir.');
        }
    }
}
