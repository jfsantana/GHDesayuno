<?php

namespace App\Http\Controllers;

use App\Models\Hotel;
use App\Models\Tarjeta;
use App\Support\Tarjetas\EstadoDelDia;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/**
 * Página del huésped (SPEC §3.2): solo consulta, sin sesión, sin datos personales.
 * Desde la v0.1 (Fase 4.3) muestra los desayunos de su habitación, calculados del ICG (4.2).
 */
class ConsultaTarjetaController extends Controller
{
    public function __invoke(string $token): View
    {
        $tarjeta = preg_match('/^[a-f0-9]{48}$/', $token) ? Tarjeta::with('reserva')->where('token_qr', $token)->first() : null;

        if (! $tarjeta) {
            return view('tarjeta.consulta', ['tarjeta' => null]);
        }

        $hab = $tarjeta->habitacionIcg();

        return view('tarjeta.consulta', [
            'tarjeta' => $tarjeta,
            'hotel' => Hotel::actual(),
            'estado' => EstadoDelDia::de($tarjeta, CarbonImmutable::today()),
            'estados' => EstadoDelDia::porTipo($tarjeta, CarbonImmutable::today()),
            'dias' => $hab?->dias() ?? [],
        ]);
    }
}
