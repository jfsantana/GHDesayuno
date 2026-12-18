<?php

namespace App\Support\Derechos;

use App\Models\Hotel;
use App\Models\Producto;
use App\Models\ReservaRef;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgIncompleto;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Tarjetas\TicketsHabitacion;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mantiene al día los desayunos por habitación (V0.1 S1 a S4).
 * - releer(): lee una reserva del ICG y reemplaza sus habitaciones y derechos.
 * - vuelta(): revisión periódica (cada 2 minutos): las reservas modificadas desde la vuelta anterior y las pendientes.
 * - cola(): aviso inmediato (cada 10 segundos): las reservas que anotó el disparador del ICG.
 * Las tres releen con un candado por reserva en nuestra base: si llegan juntas, la segunda espera y
 * encuentra todo al día. El ICG solo se lee.
 */
final class Sincronizador
{
    public function __construct(private IcgGateway $icg, private CalculoDerechos $calculo, private TicketsHabitacion $tickets) {}

    /**
     * Relee la reserva. Null si no existe en el ICG (se borran sus desayunos calculados).
     *
     * @throws IcgNoDisponible si el ICG no responde (la reserva queda pendiente)
     * @throws LockTimeoutException si otra relectura de la misma reserva no terminó a tiempo
     */
    public function releer(string $numero): ?ReservaRef
    {
        $numero = trim($numero);

        return Cache::lock('icg-reserva-'.$numero, 120)->block((int) config('desayunos.icg.espera_candado', 20), fn () => $this->releerConCandado($numero));
    }

    /**
     * Revisión periódica. Avanza la marca hasta el último MODIFICADO leído; si una reserva falló porque el ICG
     * no respondió, la marca se queda antes de ella para que vuelva en la vuelta siguiente.
     *
     * @return array{leidas: int, fallidas: int}
     */
    public function vuelta(): array
    {
        $hotel = Hotel::actual();
        $marca = $hotel?->icg_revisado_hasta ? CarbonImmutable::parse($hotel->icg_revisado_hasta) : null;

        $lista = $this->icg->modificadas($marca, CarbonImmutable::today());
        $pendientes = ReservaRef::where('pendiente_icg', true)->pluck('num_reserva')->all();
        $numeros = array_values(array_unique([...array_column($lista, 'numero'), ...$pendientes]));

        $fallidas = $this->releerVarias($numeros);

        $modificados = array_filter($lista, fn ($f) => $f['modificado'] !== null);
        $retenidas = array_filter($modificados, fn ($f) => in_array($f['numero'], $fallidas, true));
        $nueva = $retenidas ? min(array_column($retenidas, 'modificado')) : ($modificados ? max(array_column($modificados, 'modificado')) : null);

        if ($hotel && $nueva) {
            $hotel->forceFill(['icg_revisado_hasta' => $nueva])->save();
        }

        return ['leidas' => count($numeros) - count($fallidas), 'fallidas' => count($fallidas)];
    }

    /**
     * Aviso inmediato: relee las reservas que anotó el disparador del ICG.
     *
     * @return array{leidas: int, fallidas: int}
     */
    public function cola(int $maximo = 200): array
    {
        $numeros = $this->icg->tomarCola($maximo);
        $fallidas = $this->releerVarias($numeros);

        return ['leidas' => count($numeros) - count($fallidas), 'fallidas' => count($fallidas)];
    }

    /**
     * @param  list<string>  $numeros
     * @return list<string> las que no se pudieron leer porque el ICG no respondió o estaban ocupadas
     */
    private function releerVarias(array $numeros): array
    {
        $fallidas = [];

        foreach ($numeros as $numero) {
            try {
                $this->releer($numero);
            } catch (IcgNoDisponible|LockTimeoutException) {
                $fallidas[] = $numero;
            } catch (Throwable $e) {
                // Un error que no es del ICG no frena la vuelta: queda pendiente, con el error, y se avisa.
                $this->marcarPendiente($numero, $e);
                report($e);
            }
        }

        return $fallidas;
    }

    private function releerConCandado(string $numero): ?ReservaRef
    {
        $hotel = Hotel::actual();

        try {
            $reserva = $this->icg->buscarReserva($numero);

            if (! $reserva) {
                return $this->olvidar($numero);
            }

            $noches = $this->icg->noches($numero);
            // Los artículos de las comidas del hotel (Fase 4.7): régimen o consumo, cada uno de una comida.
            $productos = Producto::articulosIcg($hotel);
            $adicionales = $this->icg->adicionales($numero, array_map('strval', array_keys($productos)));
        } catch (IcgNoDisponible $e) {
            $this->marcarPendiente($numero, $e);

            throw $e;
        }

        $habitaciones = $this->calculo->calcular($reserva, $noches, $adicionales, (bool) $hotel?->bebes_desayunan, $productos);

        $ref = DB::transaction(function () use ($reserva, $habitaciones) {
            $ref = ReservaRef::fotografiar($reserva);
            $ref->habitacionesIcg()->delete();

            foreach ($habitaciones as $h) {
                $derechos = $h['derechos'];
                unset($h['derechos']);
                $ref->habitacionesIcg()->create($h)->derechos()->createMany($derechos);
            }

            $ref->update(['derechos_leidos_en' => now(), 'pendiente_icg' => false, 'intentos_icg' => 0, 'error_icg' => null]);

            return $ref;
        });

        // Tickets por habitación (Fase 4.3): se crean, se reenvían o se anulan con lo recién leído.
        $this->tickets->actualizar($ref);

        return $ref;
    }

    /** La reserva ya no existe en el ICG: quedan sin desayunos calculados. */
    private function olvidar(string $numero): null
    {
        $ref = ReservaRef::where('num_reserva', $numero)->first();

        if ($ref) {
            DB::transaction(function () use ($ref) {
                $ref->habitacionesIcg()->delete();
                $ref->update(['derechos_leidos_en' => now(), 'pendiente_icg' => false, 'intentos_icg' => 0, 'error_icg' => 'La reserva no existe en el ICG.']);
            });
            $this->tickets->actualizar($ref);
        }

        return null;
    }

    /** Solo si ya la conocemos; una reserva nueva que falla la vuelve a traer la revisión periódica. */
    private function marcarPendiente(string $numero, Throwable $e): void
    {
        ReservaRef::where('num_reserva', $numero)->update([
            'pendiente_icg' => true,
            'intentos_icg' => DB::raw('intentos_icg + 1'),
            'error_icg' => mb_substr(match (true) {
                $e instanceof IcgIncompleto => $e->getMessage(),
                $e instanceof IcgNoDisponible => 'El ICG no respondió.',
                default => class_basename($e).': '.$e->getMessage(),
            }, 0, 255),
        ]);
    }
}
