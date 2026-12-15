<?php

namespace App\Http\Controllers;

use App\Models\Hotel;
use App\Models\Tarjeta;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Tarjetas\EstadoDelDia;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/**
 * Página del huésped (SPEC §3.2): solo consulta, sin sesión, sin datos personales.
 * Lo de hoy sale del ICG; si no responde, de la foto de la última lectura.
 */
class ConsultaTarjetaController extends Controller
{
    public function __invoke(string $token, IcgGateway $icg): View
    {
        $tarjeta = preg_match('/^[a-f0-9]{48}$/', $token) ? Tarjeta::with('reserva')->where('token_qr', $token)->first() : null;

        if (! $tarjeta) {
            return view('tarjeta.consulta', ['tarjeta' => null]);
        }

        $hoy = CarbonImmutable::today();
        $deFoto = false;

        try {
            $reserva = $tarjeta->estaActiva() ? $icg->buscarReserva($tarjeta->reserva->num_reserva) : null;
        } catch (IcgNoDisponible) {
            $reserva = $tarjeta->reserva->comoReservaIcg();
            $deFoto = true;
        }

        return view('tarjeta.consulta', [
            'tarjeta' => $tarjeta,
            'hotel' => Hotel::actual(),
            'estado' => EstadoDelDia::de($tarjeta, $reserva, $hoy, $deFoto),
        ]);
    }
}
