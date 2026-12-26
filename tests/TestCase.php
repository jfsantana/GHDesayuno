<?php

namespace Tests;

use App\Models\Tarjeta;
use App\Support\Derechos\Sincronizador;
use App\Support\Icg\IcgFalso;
use App\Support\Icg\IcgGateway;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected IcgFalso $icg;

    protected function setUp(): void
    {
        parent::setUp();

        // Las pruebas no dependen de haber compilado el frontend.
        $this->withoutVite();

        // Las pruebas nunca tocan el ICG real (CLAUDE.md): siempre el doble en memoria.
        $this->app->instance(IcgGateway::class, $this->icg = new IcgFalso);
    }

    /**
     * Ticket por habitación (V0.1 Fase 4.3) como lo crea el sistema: una reserva con una habitación Ocupada,
     * sus noches con régimen y sus adicionales (fecha => unidades) en el ICG falso, y la relectura.
     * Las noches dan desayuno la mañana siguiente: el día de entrada solo hay adicionales.
     *
     * @param  array<string, int>  $adicionales
     */
    protected function ticketHabitacion(
        string $numero,
        string $entrada,
        string $salida,
        int $pax = 2,
        int $ninos = 0,
        int $habitacion = 101,
        string $regimen = 'DI',
        array $adicionales = [],
        ?string $checkinEn = null,
    ): Tarjeta {
        $this->icg->agregarReserva($numero, $entrada, $salida, lineas: [
            IcgFalso::linea(entrada: $entrada, salida: $salida, habitacion: $habitacion, regimen: $regimen, pax: $pax, ninos: $ninos, checkinEn: $checkinEn),
        ]);
        $this->icg->agregarNoches($numero, $entrada, $salida, regimen: $regimen, conDesayuno: $regimen === 'DI', adultos: $pax, ninos: $ninos);

        foreach ($adicionales as $fecha => $unidades) {
            $this->icg->agregarAdicional($numero, $fecha, $unidades);
        }

        app(Sincronizador::class)->releer($numero);

        return Tarjeta::whereHas('reserva', fn ($q) => $q->where('num_reserva', $numero))->where('linea', 1)->latest('id')->firstOrFail();
    }
}
