<?php

namespace App\Http\Controllers\Tarjetas;

use App\Http\Controllers\Controller;
use App\Models\ContactoCambio;
use App\Models\Hotel;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use App\Support\Enmascarar;
use App\Support\Envios\GeneradorQr;
use App\Support\Icg\ContactoIcg;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Icg\OcupanteIcg;
use App\Support\Icg\ReservaInexistente;
use App\Support\Tarjetas\Anulacion;
use App\Support\Tarjetas\Conciliacion;
use App\Support\Tarjetas\EstadoDelDia;
use App\Support\Tarjetas\NoSePuedeEmitir;
use App\Support\Tarjetas\TicketsHabitacion;
use App\Support\Tarjetas\TicketsManuales;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Buscar ticket (V0.1 R15 a R17, Fase 4.3), para recepción y administración: por número de reserva, por número de
 * habitación o por código. Muestra los ocupantes (nombre y contacto enmascarado) para validar con el documento.
 * Lo buscado viaja por POST y queda en la sesión, nunca en la dirección. Rutas recepcion.tarjetas.* y admin.tarjetas.*.
 */
class BuscarTarjetaController extends Controller
{
    private const SESION = 'tarjetas.busqueda';

    public function index(Request $request, IcgGateway $icg): View
    {
        $busqueda = $request->session()->get(self::SESION);
        $datos = ['ruta' => $this->ruta($request), 'busqueda' => $busqueda, 'tarjetas' => null, 'porConciliar' => Conciliacion::pendientes()];

        if (! is_array($busqueda)) {
            return view('tarjetas.buscar', $datos);
        }

        $tarjetas = $this->consulta($busqueda)->with(['reserva', 'beneficiario', 'emisor', 'conciliadaCon', 'envios' => fn ($q) => $q->latest('id')])
            ->orderByRaw("FIELD(estado, 'ACTIVA', 'ANULACION_SOLICITADA') DESC")->latest('id')->paginate(5);
        $hoy = CarbonImmutable::today();
        $estados = $tarjetas->getCollection()->mapWithKeys(fn (Tarjeta $t) => [$t->id => EstadoDelDia::de($t, $hoy)]);

        // Ocupantes de cada habitación, leídos del ICG una vez por reserva.
        $ocupantes = [];
        $sinIcg = false;

        foreach ($tarjetas->getCollection()->filter(fn (Tarjeta $t) => ! $t->esManual() && $t->linea !== null && $t->estaActiva()) as $t) {
            $numero = $t->reserva->num_reserva;

            try {
                $ocupantes[$numero] ??= $icg->ocupantes($numero);
            } catch (IcgNoDisponible) {
                $ocupantes[$numero] = [];
                $sinIcg = true;
            }
        }

        return view('tarjetas.buscar', ['tarjetas' => $tarjetas, 'estados' => $estados, 'ocupantes' => $ocupantes, 'sinIcg' => $sinIcg] + $datos);
    }

    public function buscar(Request $request): RedirectResponse
    {
        $termino = $request->input('por') === 'beneficiario'
            ? trim(preg_replace('/\s+/', ' ', (string) $request->input('termino')))
            : Str::upper(preg_replace('/\s+/', '', (string) $request->input('termino')));
        $request->merge(['termino' => $termino]);
        $datos = $request->validate([
            'por' => ['nullable', 'in:reserva,habitacion,codigo,beneficiario'],
            'termino' => ['required', $request->input('por') === 'beneficiario' ? 'min:3' : 'regex:/^(\d{1,9}|['.Tarjeta::ALFABETO_CODIGO.']{6})$/', 'max:150'],
        ], [
            'termino.min' => 'Escribe al menos 3 letras del nombre del beneficiario.',
            'termino.required' => 'Escribe el número de reserva, de habitación o el código del ticket.',
            'termino.regex' => 'Escribe solo el número (reserva o habitación) o un código de 6 caracteres.',
        ]);

        $busqueda = ['por' => $datos['por'] ?? $this->deducir($datos['termino']), 'termino' => $datos['termino']];
        $hay = $this->consulta($busqueda)->exists();

        Auditor::registrar('TARJETA_BUSCADA', 'tarjetas', despues: ['por' => $busqueda['por'], 'encontrada' => $hay], usuarioId: $request->user()->id);

        if (! $hay) {
            $request->session()->forget(self::SESION);

            return redirect()->route($this->ruta($request).'.index')->withInput()->withErrors(['termino' => match ($busqueda['por']) {
                'codigo' => 'No hay ningún ticket con ese código.',
                'habitacion' => 'Esa habitación no tiene tickets activos.',
                'beneficiario' => 'No hay tickets manuales de un beneficiario con ese nombre.',
                default => 'Esa reserva no tiene tickets.',
            }]);
        }

        $request->session()->put(self::SESION, $busqueda);

        return redirect()->route($this->ruta($request).'.index');
    }

    public function envios(Request $request, Tarjeta $tarjeta): View
    {
        $this->exigirEnBusqueda($request, $tarjeta);

        return view('tarjetas.envios', [
            'ruta' => $this->ruta($request),
            'tarjeta' => $tarjeta,
            'envios' => $tarjeta->envios()->with('solicitante')->latest('id')->paginate(20),
        ]);
    }

    /** Reenvía el mismo código a todos los ocupantes con contacto válido, o solo a uno (R17). */
    public function reenviar(Request $request, Tarjeta $tarjeta, TicketsHabitacion $tickets, TicketsManuales $manuales): RedirectResponse
    {
        $this->exigirEnBusqueda($request, $tarjeta);
        $orden = $request->validate(['orden' => ['nullable', 'integer', 'min:0']])['orden'] ?? null;

        try {
            $n = $tarjeta->esManual() ? $manuales->reenviar($tarjeta, $request->user()) : $tickets->reenviar($tarjeta, $request->user(), $orden === null ? null : (int) $orden);
        } catch (NoSePuedeEmitir|IcgNoDisponible $e) {
            return back()->withErrors(['reenviar' => $e->getMessage()]);
        }

        return back()->with('exito', "Ticket {$tarjeta->codigo} reenviado ({$n} envío(s), mismo código y QR).");
    }

    /** Corrige el teléfono y/o el correo de un ocupante en el ICG (R16), y opcionalmente le reenvía el ticket. */
    public function corregirOcupante(Request $request, Tarjeta $tarjeta, IcgGateway $icg, TicketsHabitacion $tickets): RedirectResponse
    {
        $this->exigirEnBusqueda($request, $tarjeta);
        $datos = $request->validate([
            'orden' => ['required', 'integer', 'min:0'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'correo' => ['nullable', 'string', 'max:255'],
        ]);
        $telefono = blank($datos['telefono'] ?? null) ? null : ContactoIcg::limpiarTelefono($datos['telefono']);
        $correo = blank($datos['correo'] ?? null) ? null : mb_strtolower(trim($datos['correo']));
        $error = match (true) {
            $tarjeta->linea === null || ! $tarjeta->estaActiva() => 'Solo se corrige el contacto de los ocupantes de un ticket activo.',
            $telefono === null && $correo === null => 'Escribe el teléfono o el correo que hay que corregir.',
            $telefono !== null && (! ContactoIcg::telefonoValido($telefono) || strlen($telefono) > 15) => 'El teléfono no es válido: escribe al menos 7 dígitos, con código de país.',
            $correo !== null && ! ContactoIcg::correoValido($correo) => 'El correo no es válido.',
            default => null,
        };

        if ($error) {
            return back()->withInput()->withErrors(['ocupante' => $error]);
        }

        $numero = $tarjeta->reserva->num_reserva;
        $orden = (int) $datos['orden'];

        try {
            $antes = $icg->actualizarOcupante($numero, $tarjeta->linea, $orden, $telefono, $correo);
        } catch (IcgNoDisponible|ReservaInexistente) {
            return back()->withInput()->withErrors(['ocupante' => 'No se pudo guardar en el ICG: no respondió o el ocupante ya no está. No se cambió nada.']);
        }

        $cambios = array_filter([
            ContactoCambio::TELEFONO => $telefono === null ? null : [Enmascarar::telefono($antes->telefono), Enmascarar::telefono($telefono)],
            ContactoCambio::CORREO => $correo === null ? null : [Enmascarar::correo($antes->correo), Enmascarar::correo($correo)],
        ]);

        foreach ($cambios as $campo => [$valorAntes, $valorDespues]) {
            ContactoCambio::create([
                'num_reserva' => $numero, 'campo' => $campo, 'valor_antes_enmascarado' => $valorAntes,
                'valor_despues_enmascarado' => $valorDespues, 'usuario_id' => $request->user()->id, 'escrito_en_icg' => true,
            ]);
        }

        Auditor::registrar('OCUPANTE_CONTACTO_CORREGIDO', $tarjeta,
            antes: array_map(fn ($c) => $c[0], $cambios) + ['linea' => $tarjeta->linea, 'orden' => $orden],
            despues: array_map(fn ($c) => $c[1], $cambios) + ['linea' => $tarjeta->linea, 'orden' => $orden]);

        $mensaje = 'Contacto del ocupante corregido en el ICG.';

        if ($request->boolean('reenviar') && $tarjeta->estado === Tarjeta::ACTIVA) {
            try {
                $tickets->reenviar($tarjeta, $request->user(), $orden);
                $mensaje .= ' Se le reenvió el ticket.';
            } catch (NoSePuedeEmitir|IcgNoDisponible $e) {
                $mensaje .= ' No se pudo reenviar: '.$e->getMessage();
            }
        }

        return back()->with('exito', $mensaje);
    }

    /** Ticket impreso en 80 mm (R17): habitación, QR, código y desayunos por día. Sin nombres ni contacto. */
    public function imprimir(Request $request, Tarjeta $tarjeta): View
    {
        $this->exigirEnBusqueda($request, $tarjeta);
        abort_unless(($tarjeta->esManual() || $tarjeta->linea !== null) && $tarjeta->estaActiva(), 404);

        return $this->vistaImpresa($tarjeta);
    }

    /** Ticket de 80 mm, sin nombres (V0.1 R17; Fase 4.4, decisión 4). */
    public function vistaImpresa(Tarjeta $tarjeta): View
    {
        Auditor::registrar('TICKET_IMPRESO', $tarjeta, despues: ['codigo' => $tarjeta->codigo]);

        return view('tarjetas.imprimir', [
            'tarjeta' => $tarjeta,
            'hotel' => Hotel::actual(),
            'qr' => 'data:image/png;base64,'.base64_encode(GeneradorQr::png($tarjeta->urlConsulta())),
            'dias' => $tarjeta->esManual() ? [] : ($tarjeta->habitacionIcg()?->dias() ?? []),
        ]);
    }

    /** Recepción concilia una contingencia con el ticket de su habitación (R29). */
    public function conciliar(Request $request, Tarjeta $tarjeta, Conciliacion $conciliacion): RedirectResponse
    {
        try {
            $conciliacion->conciliar($tarjeta, $request->user());
        } catch (NoSePuedeEmitir $e) {
            return back()->withErrors(['conciliar' => $e->getMessage()]);
        }

        return back()->with('exito', "Contingencia {$tarjeta->codigo} conciliada: el huésped sigue con el ticket de su habitación.");
    }

    public function anular(Request $request, Tarjeta $tarjeta, Anulacion $anulacion): RedirectResponse
    {
        $this->exigirEnBusqueda($request, $tarjeta);
        $datos = $request->validate(
            ['motivo' => ['required', 'string', 'min:10', 'max:500']],
            ['motivo.required' => 'Escribe el motivo de la anulación.', 'motivo.min' => 'El motivo debe explicar la razón (al menos 10 caracteres).'],
        );

        try {
            $anulacion->solicitar($tarjeta, $datos['motivo'], $request->user());
        } catch (NoSePuedeEmitir $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return back()->with('exito', "Se pidió anular el ticket {$tarjeta->codigo}. Queda en espera de la aprobación del ".($tarjeta->esManual() ? 'gerente' : 'administrador').'.');
    }

    /** @param  array{por: string, termino: string}  $busqueda */
    private function consulta(array $busqueda): Builder
    {
        $termino = $busqueda['termino'];

        $consulta = match ($busqueda['por']) {
            'codigo' => Tarjeta::where('codigo', $termino),
            // Por habitación: solo los tickets activos o en anulación (las reservas que están en casa).
            'habitacion' => Tarjeta::where('habitacion', ctype_digit($termino) ? (int) $termino : -1)->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS),
            'beneficiario' => Tarjeta::whereIn('tipo', Tarjeta::TIPOS_MANUALES)
                ->whereHas('beneficiario', fn ($q) => $q->where('nombre', 'like', '%'.addcslashes($termino, '%_\\').'%')),
            default => Tarjeta::whereHas('reserva', fn ($q) => $q->where('num_reserva', $termino)),
        };

        // Los tickets de trabajadores (internos) no los ve recepción: son del gerente.
        return $consulta->when(request()->user()?->rol === User::RECEPCIONISTA, fn (Builder $q) => $q->where('tipo', '!=', Tarjeta::INTERNO));
    }

    /** Sin decir por qué buscar: letras = código; números = reserva, o código de 6 dígitos si no es una reserva con tickets. */
    private function deducir(string $termino): string
    {
        if (! ctype_digit($termino)) {
            return 'codigo';
        }

        $esReserva = $this->consulta(['por' => 'reserva', 'termino' => $termino])->exists();

        return ! $esReserva && strlen($termino) === 6 && Tarjeta::where('codigo', $termino)->exists() ? 'codigo' : 'reserva';
    }

    /** Las acciones sobre un ticket solo valen para los de la búsqueda en curso. */
    private function exigirEnBusqueda(Request $request, Tarjeta $tarjeta): void
    {
        $busqueda = $request->session()->get(self::SESION);
        abort_unless(is_array($busqueda) && $this->consulta($busqueda)->whereKey($tarjeta->id)->exists(), 404);
    }

    private function ruta(Request $request): string
    {
        return $request->routeIs('admin.*') ? 'admin.tarjetas' : 'recepcion.tarjetas';
    }

    /** @return list<OcupanteIcg> */
    public static function ocupantesDe(array $ocupantes, Tarjeta $tarjeta): array
    {
        if ($tarjeta->esManual() || ! $tarjeta->reserva) {
            return [];
        }

        return array_values(array_filter($ocupantes[$tarjeta->reserva->num_reserva] ?? [], fn (OcupanteIcg $o) => $o->linea === $tarjeta->linea));
    }
}
