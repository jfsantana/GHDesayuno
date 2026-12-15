<?php

namespace App\Http\Controllers\Tarjetas;

use App\Http\Controllers\Controller;
use App\Models\Envio;
use App\Models\ReservaRef;
use App\Models\Tarjeta;
use App\Support\Auditoria\Auditor;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Tarjetas\Anulacion;
use App\Support\Tarjetas\Emision;
use App\Support\Tarjetas\EstadoDelDia;
use App\Support\Tarjetas\NoSePuedeEmitir;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Buscar tarjeta (SPEC §3.3), para recepción y administración. Lo buscado viaja por POST y queda
 * en la sesión, nunca en la dirección. Las rutas existen como recepcion.tarjetas.* y admin.tarjetas.*.
 */
class BuscarTarjetaController extends Controller
{
    private const SESION = 'tarjetas.busqueda';

    public function index(Request $request, IcgGateway $icg): View
    {
        $numero = $request->session()->get(self::SESION);
        $ref = $numero ? ReservaRef::where('num_reserva', $numero)->first() : null;
        $datos = ['ruta' => $this->ruta($request), 'numero' => $numero, 'ref' => $ref, 'tarjetas' => null];

        if (! $ref) {
            return view('tarjetas.buscar', $datos);
        }

        $tarjetas = $ref->tarjetas()->with(['envios' => fn ($q) => $q->latest('id')])->latest('id')->paginate(5);
        $hoy = CarbonImmutable::today();
        $deFoto = false;

        try {
            $reserva = $tarjetas->getCollection()->contains(fn (Tarjeta $t) => $t->estaActiva()) ? $icg->buscarReserva($numero) : null;
        } catch (IcgNoDisponible) {
            $reserva = $ref->comoReservaIcg();
            $deFoto = true;
        }

        $estados = $tarjetas->getCollection()->mapWithKeys(fn (Tarjeta $t) => [$t->id => EstadoDelDia::de($t, $reserva, $hoy, $deFoto)]);
        $contacto = null;

        if ($tarjetas->getCollection()->contains(fn (Tarjeta $t) => $t->estado === Tarjeta::ACTIVA)) {
            try {
                $contacto = $icg->contacto($numero);
            } catch (IcgNoDisponible) {
                $contacto = null;
            }
        }

        return view('tarjetas.buscar', ['tarjetas' => $tarjetas, 'estados' => $estados, 'contacto' => $contacto, 'deFoto' => $deFoto] + $datos);
    }

    public function buscar(Request $request): RedirectResponse
    {
        $termino = Str::upper(preg_replace('/\s+/', '', (string) $request->input('termino')));
        $request->merge(['termino' => $termino]);
        $request->validate(
            ['termino' => ['required', 'regex:/^(\d{1,9}|['.Tarjeta::ALFABETO_CODIGO.']{6})$/']],
            ['termino.required' => 'Escribe el número de reserva o el código de la tarjeta.', 'termino.regex' => 'Escribe un número de reserva (solo números) o un código de tarjeta de 6 caracteres.'],
        );

        [$ref, $tipo] = $this->encontrar($termino);

        Auditor::registrar('TARJETA_BUSCADA', 'reservas_ref', $ref?->id, despues: ['por' => $tipo, 'encontrada' => $ref !== null], usuarioId: $request->user()->id);

        if (! $ref) {
            $request->session()->forget(self::SESION);

            return redirect()->route($this->ruta($request).'.index')->withInput()
                ->withErrors(['termino' => $tipo === 'codigo' ? 'No hay ninguna tarjeta con ese código.' : 'Esa reserva no tiene tarjetas.']);
        }

        $request->session()->put(self::SESION, $ref->num_reserva);

        return redirect()->route($this->ruta($request).'.index');
    }

    public function envios(Request $request, Tarjeta $tarjeta): View
    {
        abort_unless($request->session()->get(self::SESION) === $tarjeta->reserva->num_reserva, 404);

        return view('tarjetas.envios', [
            'ruta' => $this->ruta($request),
            'tarjeta' => $tarjeta,
            'envios' => $tarjeta->envios()->with('solicitante')->latest('id')->paginate(20),
        ]);
    }

    public function reenviar(Request $request, Tarjeta $tarjeta, Emision $emision): RedirectResponse
    {
        $datos = $request->validate([
            'canales' => ['required', 'array', 'min:1'],
            'canales.*' => ['in:'.implode(',', Envio::CANALES)],
            'telefono' => ['nullable', 'string', 'max:30'],
            'correo' => ['nullable', 'string', 'max:255'],
            'guardar_en_icg' => ['nullable', 'boolean'],
        ], ['canales.required' => 'Elige por dónde reenviar: correo, WhatsApp o ambos.']);

        try {
            $emision->reenviar($tarjeta, $datos['telefono'] ?? null, $datos['correo'] ?? null, $request->boolean('guardar_en_icg', true), $request->user(), $datos['canales']);
        } catch (NoSePuedeEmitir|IcgNoDisponible $e) {
            return back()->withInput()->withErrors(['reenviar' => $e->getMessage()])
                ->with('contacto_no_guardado', $e instanceof NoSePuedeEmitir && $e->contactoNoGuardado);
        }

        $canales = collect($datos['canales'])->map(fn ($c) => $c === Envio::CORREO ? 'correo' : 'WhatsApp')->join(' y ');

        return back()->with('exito', "Tarjeta {$tarjeta->codigo} reenviada por {$canales} (mismo código y QR).");
    }

    public function anular(Request $request, Tarjeta $tarjeta, Anulacion $anulacion): RedirectResponse
    {
        $datos = $request->validate(
            ['motivo' => ['required', 'string', 'min:10', 'max:500']],
            ['motivo.required' => 'Escribe el motivo de la anulación.', 'motivo.min' => 'El motivo debe explicar la razón (al menos 10 caracteres).'],
        );

        try {
            $anulacion->solicitar($tarjeta, $datos['motivo'], $request->user());
        } catch (NoSePuedeEmitir $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return back()->with('exito', "Se pidió anular la tarjeta {$tarjeta->codigo}. Queda en espera de la aprobación del administrador.");
    }

    /** @return array{0: ?ReservaRef, 1: string} */
    private function encontrar(string $termino): array
    {
        $porCodigo = fn () => Tarjeta::where('codigo', $termino)->first()?->reserva;

        if (! ctype_digit($termino)) {
            return [$porCodigo(), 'codigo'];
        }

        $ref = ReservaRef::where('num_reserva', $termino)->whereHas('tarjetas')->first();

        // Un código puede tener solo dígitos (2-9): si no es una reserva con tarjetas, se prueba como código.
        if (! $ref && strlen($termino) === 6 && ($porCodigoRef = $porCodigo())) {
            return [$porCodigoRef, 'codigo'];
        }

        return [$ref, 'reserva'];
    }

    private function ruta(Request $request): string
    {
        return $request->routeIs('admin.*') ? 'admin.tarjetas' : 'recepcion.tarjetas';
    }
}
