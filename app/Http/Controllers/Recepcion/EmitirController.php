<?php

namespace App\Http\Controllers\Recepcion;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Tarjeta;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Tarjetas\Emision;
use App\Support\Tarjetas\EstadoDelDia;
use App\Support\Tarjetas\NoSePuedeEmitir;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Emitir tarjeta (SPEC §3.1). El número de reserva viaja por POST y se guarda en la sesión,
 * nunca en la dirección.
 */
class EmitirController extends Controller
{
    private const SESION = 'recepcion.numero';

    public function __construct(private readonly Emision $emision) {}

    public function index(Request $request): View
    {
        $numero = $request->session()->get(self::SESION);
        $datos = ['numero' => $numero, 'hotel' => Hotel::actual(), 'serie' => config('desayunos.icg.serie'), 'hoy' => CarbonImmutable::today()];

        if ($numero === null) {
            return view('recepcion.emitir', $datos);
        }

        try {
            $consulta = $this->emision->consultar($numero);
        } catch (NoSePuedeEmitir|IcgNoDisponible $e) {
            return view('recepcion.emitir', $datos + ['error' => $e->getMessage()]);
        }

        $tarjeta = $consulta['tarjeta'];

        return view('recepcion.emitir', $datos + $consulta + [
            'motivo' => $consulta['reserva']->motivoSinServicio($datos['hoy']),
            'estado' => $tarjeta ? EstadoDelDia::de($tarjeta, $consulta['reserva'], $datos['hoy']) : null,
            'emitida' => $tarjeta && $request->session()->get('recepcion.emitida') === $tarjeta->id,
        ]);
    }

    public function consultar(Request $request): RedirectResponse
    {
        $datos = $request->validate(
            ['numero' => ['required', 'regex:/^\d{1,9}$/']],
            ['numero.required' => 'Escribe el número de reserva.', 'numero.regex' => 'El número de reserva solo lleva números.'],
        );

        $request->session()->put(self::SESION, $datos['numero']);
        $request->session()->forget('recepcion.emitida');

        return redirect()->route('recepcion.emitir');
    }

    public function limpiar(Request $request): RedirectResponse
    {
        $request->session()->forget([self::SESION, 'recepcion.emitida']);

        return redirect()->route('recepcion.emitir');
    }

    public function store(Request $request): RedirectResponse
    {
        $numero = $request->session()->get(self::SESION) ?? abort(422, 'Consulta primero la reserva.');
        $datos = $this->contacto($request);

        try {
            $tarjeta = $this->emision->emitir($numero, $datos['telefono'] ?? null, $datos['correo'] ?? null, $request->boolean('guardar_en_icg', true), $request->user());
        } catch (NoSePuedeEmitir|IcgNoDisponible $e) {
            return $this->error($e);
        }

        $request->session()->put('recepcion.emitida', $tarjeta->id);

        return redirect()->route('recepcion.emitir')->with('exito', "Tarjeta {$tarjeta->codigo} emitida. Se enviará por correo y WhatsApp.");
    }

    public function reenviar(Request $request, Tarjeta $tarjeta): RedirectResponse
    {
        $datos = $this->contacto($request);

        try {
            $this->emision->reenviar($tarjeta, $datos['telefono'] ?? null, $datos['correo'] ?? null, $request->boolean('guardar_en_icg', true), $request->user());
        } catch (NoSePuedeEmitir|IcgNoDisponible $e) {
            return $this->error($e);
        }

        return redirect()->route('recepcion.emitir')->with('exito', "Tarjeta {$tarjeta->codigo} reenviada por correo y WhatsApp (mismo código y QR).");
    }

    private function contacto(Request $request): array
    {
        return $request->validate([
            'telefono' => ['nullable', 'string', 'max:30'],
            'correo' => ['nullable', 'string', 'max:255'],
            'guardar_en_icg' => ['nullable', 'boolean'],
        ]);
    }

    private function error(NoSePuedeEmitir|IcgNoDisponible $e): RedirectResponse
    {
        return redirect()->route('recepcion.emitir')
            ->withInput()
            ->withErrors(['emitir' => $e->getMessage()])
            ->with('contacto_no_guardado', $e instanceof NoSePuedeEmitir && $e->contactoNoGuardado);
    }
}
