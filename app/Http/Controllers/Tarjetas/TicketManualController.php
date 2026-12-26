<?php

namespace App\Http\Controllers\Tarjetas;

use App\Http\Controllers\Controller;
use App\Models\Beneficiario;
use App\Models\Envio;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use App\Support\Enmascarar;
use App\Support\Icg\ContactoIcg;
use App\Support\Tarjetas\Anulacion;
use App\Support\Tarjetas\NoSePuedeEmitir;
use App\Support\Tarjetas\TicketsManuales;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Tickets manuales (V0.1 R24 a R28): lista, creación y, para el gerente, anulación directa.
 * Rutas recepcion.manuales.* y gerente.manuales.*.
 */
class TicketManualController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'tipo' => ['nullable', Rule::in(Tarjeta::TIPOS_MANUALES)],
            'beneficiario' => ['nullable', 'integer'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return view('tarjetas.manuales.index', [
            'ruta' => $this->ruta($request),
            'filtros' => $filtros,
            'puedeCrear' => TicketsManuales::tiposDe($request->user()) !== [],
            'beneficiarios' => Beneficiario::visiblesPara($request->user())->orderBy('nombre')->get(['id', 'nombre']),
            'tickets' => Tarjeta::with(['beneficiario', 'emisor', 'lineas'])->whereIn('tipo', Tarjeta::TIPOS_MANUALES)
                ->when($request->user()->rol === User::RECEPCIONISTA, fn ($q) => $q->where('tipo', '!=', Tarjeta::INTERNO))
                ->when($filtros['tipo'] ?? null, fn ($q, $t) => $q->where('tipo', $t))
                ->when($filtros['beneficiario'] ?? null, fn ($q, $b) => $q->where('beneficiario_id', $b))
                ->when($filtros['desde'] ?? null, fn ($q, $d) => $q->whereDate('emitida_en', '>=', $d))
                ->when($filtros['hasta'] ?? null, fn ($q, $d) => $q->whereDate('emitida_en', '<=', $d))
                ->latest('emitida_en')->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $tipos = TicketsManuales::tiposDe($request->user());
        abort_if($tipos === [], 403);

        return view('tarjetas.manuales.crear', [
            'ruta' => $this->ruta($request),
            'tipos' => $tipos,
            'beneficiarios' => Beneficiario::activos()->visiblesPara($request->user())->orderBy('nombre')->get(),
            'hoy' => CarbonImmutable::today()->toDateString(),
            'comidas' => TicketsManuales::comidas(),
        ]);
    }

    public function store(Request $request, TicketsManuales $manuales): RedirectResponse
    {
        $usuario = $request->user();
        $hoy = CarbonImmutable::today()->toDateString();
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(TicketsManuales::tiposDe($usuario))],
            'beneficiario_id' => ['nullable', 'required_without:nuevo', 'integer'],
            'nuevo' => ['nullable', 'boolean'],
            // Fase 4.8: la comida del ticket (por defecto, el desayuno).
            'producto_id' => ['nullable', 'integer', Rule::in(TicketsManuales::comidas()->pluck('id')->all())],
            'modo_cantidad' => ['required', Rule::in([Tarjeta::POR_DIA, Tarjeta::TOTAL])],
            'cantidad' => ['required', 'integer', 'min:1', 'max:999'],
            'desde' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$hoy],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'habitacion' => ['nullable', 'required_if:tipo,'.Tarjeta::CONTINGENCIA, 'integer', 'min:1', 'max:99999'],
            'num_reserva' => ['nullable', 'regex:/^\d{1,9}$/'],
            'observacion' => ['nullable', Rule::requiredIf(in_array($request->input('tipo'), [Tarjeta::CORTESIA, Tarjeta::CONTINGENCIA], true)), 'string', 'min:5', 'max:500'],
            'canales' => ['nullable', 'array'],
            'canales.*' => [Rule::in([...Envio::CANALES, 'IMPRESO'])],
            'correo' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'guardar_contacto' => ['nullable', 'boolean'],
        ], [
            'tipo.in' => 'Tu rol no puede crear ese tipo de ticket.',
            'producto_id.in' => 'Elige una comida a la venta.',
            'beneficiario_id.required_without' => 'Elige un beneficiario o crea uno nuevo.',
            'desde.after_or_equal' => 'La vigencia no puede empezar en un día pasado.',
            'hasta.after_or_equal' => 'El último día no puede ser antes del primero.',
            'habitacion.required_if' => 'La contingencia necesita el número de habitación.',
            'observacion.required' => 'Escribe la observación: explica el porqué del ticket.',
            'cantidad.min' => 'La cantidad debe ser al menos 1.',
        ]);
        $canales = $datos['canales'] ?? [];

        if ($canales === []) {
            return back()->withInput()->withErrors(['canales' => 'Elige cómo se entrega: correo, WhatsApp o impreso.']);
        }

        try {
            $tarjeta = DB::transaction(function () use ($request, $datos, $canales, $usuario, $manuales) {
                $beneficiario = $this->beneficiario($request, $datos, $usuario);

                return $manuales->crear([
                    'tipo' => $datos['tipo'], 'beneficiario' => $beneficiario, 'modo_cantidad' => $datos['modo_cantidad'],
                    'producto_id' => isset($datos['producto_id']) ? (int) $datos['producto_id'] : null,
                    'cantidad' => (int) $datos['cantidad'], 'desde' => $datos['desde'], 'hasta' => $datos['hasta'],
                    'habitacion' => isset($datos['habitacion']) ? (int) $datos['habitacion'] : null, 'num_reserva' => $datos['num_reserva'] ?? null,
                    'observacion' => $datos['observacion'] ?? null, 'canales' => array_values(array_intersect($canales, Envio::CANALES)),
                    'correo' => $datos['correo'] ?? null, 'telefono' => $datos['telefono'] ?? null,
                ], $usuario);
            });
        } catch (NoSePuedeEmitir $e) {
            return back()->withInput()->withErrors(['ticket' => $e->getMessage()]);
        }

        // Queda como búsqueda en curso de Buscar ticket, para reenviar, imprimir o anular desde ahí.
        $request->session()->put('tarjetas.busqueda', ['por' => 'codigo', 'termino' => $tarjeta->codigo]);
        $redirigir = $usuario->rol === User::GERENTE_HOTEL ? redirect()->route('gerente.manuales.index') : redirect()->route('recepcion.tarjetas.index');

        return $redirigir->with('exito', "Ticket de {$tarjeta->nombreTipo()} {$tarjeta->codigo} creado.")
            ->with('imprimir', in_array('IMPRESO', $canales, true) ? $this->rutaImprimir($usuario, $tarjeta) : null);
    }

    /** Impreso de 80 mm del ticket manual (también lo usa el gerente, que no tiene Buscar ticket). */
    public function imprimir(Request $request, Tarjeta $tarjeta): View
    {
        abort_unless($tarjeta->esManual() && $tarjeta->estaActiva(), 404);

        return app(BuscarTarjetaController::class)->vistaImpresa($tarjeta);
    }

    /** El gerente anula directo un ticket manual, con motivo (decisión 3 de la propuesta). */
    public function anular(Request $request, Tarjeta $tarjeta, Anulacion $anulacion): RedirectResponse
    {
        abort_unless($tarjeta->esManual(), 404);
        $motivo = $request->validate(
            ['motivo' => ['required', 'string', 'min:10', 'max:500']],
            ['motivo.required' => 'Escribe el motivo de la anulación.', 'motivo.min' => 'El motivo debe explicar la razón (al menos 10 caracteres).'],
        )['motivo'];

        try {
            $anulacion->anularDirecto($tarjeta, $motivo, $request->user());
        } catch (NoSePuedeEmitir $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return back()->with('exito', "Ticket {$tarjeta->codigo} anulado.");
    }

    /** El beneficiario elegido o uno nuevo creado en el momento; el contacto escrito se guarda en su ficha si se pide. */
    private function beneficiario(Request $request, array $datos, User $usuario): Beneficiario
    {
        if ($request->boolean('nuevo')) {
            // El tipo del beneficiario sale del tipo de ticket: trabajador para personal interno, externo para lo demás.
            $request->merge(['b_tipo' => Beneficiario::tipoPara($datos['tipo']), 'b_correo' => $datos['correo'] ?? null, 'b_telefono' => $datos['telefono'] ?? null]);
            $b = Beneficiario::create(BeneficiarioController::validar($request, 'b_') + ['creado_por' => $usuario->id, 'activo' => true]);
            Auditor::registrar('BENEFICIARIO_ALTA', $b, despues: [
                'nombre' => $b->nombre, 'tipo' => $b->tipo, 'correo' => Enmascarar::correo($b->correo), 'telefono' => Enmascarar::telefono($b->telefono),
            ]);

            return $b;
        }

        $b = Beneficiario::visiblesPara($usuario)->findOrFail($datos['beneficiario_id']);

        if ($request->boolean('guardar_contacto') && (filled($datos['correo'] ?? null) || filled($datos['telefono'] ?? null))) {
            if (filled($datos['correo'] ?? null) && ! ContactoIcg::correoValido(mb_strtolower(trim($datos['correo'])))) {
                throw new NoSePuedeEmitir('El correo no es válido.');
            }

            if (filled($datos['telefono'] ?? null) && ! ContactoIcg::telefonoValido($datos['telefono'])) {
                throw new NoSePuedeEmitir('El teléfono no es válido: escribe al menos 7 dígitos, con código de país.');
            }

            $antes = ['correo' => Enmascarar::correo($b->correo), 'telefono' => Enmascarar::telefono($b->telefono)];
            $b->update(array_filter([
                'correo' => filled($datos['correo'] ?? null) ? mb_strtolower(trim($datos['correo'])) : null,
                'telefono' => filled($datos['telefono'] ?? null) ? ContactoIcg::limpiarTelefono($datos['telefono']) : null,
            ]));
            Auditor::registrar('BENEFICIARIO_CAMBIO', $b, antes: $antes, despues: ['correo' => Enmascarar::correo($b->correo), 'telefono' => Enmascarar::telefono($b->telefono)]);
        }

        return $b;
    }

    private function rutaImprimir(User $usuario, Tarjeta $tarjeta): string
    {
        return $usuario->rol === User::GERENTE_HOTEL ? route('gerente.manuales.imprimir', $tarjeta) : route('recepcion.tarjetas.imprimir', $tarjeta);
    }

    private function ruta(Request $request): string
    {
        return $request->routeIs('gerente.*') ? 'gerente' : 'recepcion';
    }
}
