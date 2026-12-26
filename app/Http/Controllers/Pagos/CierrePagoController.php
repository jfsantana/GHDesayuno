<?php

namespace App\Http\Controllers\Pagos;

use App\Http\Controllers\Controller;
use App\Models\Ajuste;
use App\Models\CierrePago;
use App\Models\Hotel;
use App\Models\Restaurante;
use App\Models\User;
use App\Support\Pagos\CierresPago;
use App\Support\Tarjetas\NoSePuedeEmitir;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cierre de pago (V0.1 R34 a R39, Fase 4.6).
 * - Financiero: cierra, lista y ajusta (financiero.cierres.*, financiero.ajustes.*).
 * - Gerente: lista y revierte (gerente.cierres.*).
 * - Administrativo del restaurante: ve y descarga sus cierres vigentes (restaurante.cierres.*).
 */
class CierrePagoController extends Controller
{
    public function index(Request $request): View
    {
        $usuario = $request->user();
        $propio = $this->restauranteDe($usuario);
        $filtros = $request->validate([
            'restaurante' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::in([CierrePago::VIGENTE, CierrePago::REVERTIDO])],
        ]);

        return view('pagos.cierres.index', [
            'ruta' => $this->ruta($request),
            'filtros' => $filtros,
            'propio' => $propio,
            'restaurantes' => $propio ? collect() : $this->restaurantes(),
            'cierres' => CierrePago::with(['restaurante', 'cerrador', 'revertidor'])
                ->when($propio, fn ($q) => $q->where('restaurante_id', $propio->id)->vigentes())
                ->when(! $propio && ($filtros['restaurante'] ?? null), fn ($q) => $q->where('restaurante_id', $filtros['restaurante']))
                ->when(! $propio && ($filtros['estado'] ?? null), fn ($q) => $q->where('estado', $filtros['estado']))
                ->latest('cerrado_en')->latest('id')->paginate(15)->withQueryString(),
        ]);
    }

    /** Elegir restaurante y días; con ellos, el detalle por día, los ajustes y la referencia del ICG. */
    public function create(Request $request, CierresPago $cierres): View
    {
        $ayer = CarbonImmutable::yesterday()->toDateString();
        $datos = $request->validate([
            'restaurante' => ['nullable', 'integer'],
            'desde' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$ayer],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde', 'before_or_equal:'.$ayer],
        ], [
            'desde.before_or_equal' => 'Solo se cierran días anteriores a hoy.',
            'hasta.before_or_equal' => 'Solo se cierran días anteriores a hoy.',
            'hasta.after_or_equal' => 'El último día no puede ser antes del primero.',
        ]);
        $restaurante = isset($datos['restaurante']) ? Restaurante::find($datos['restaurante']) : null;
        $listo = $restaurante && filled($datos['desde'] ?? null) && filled($datos['hasta'] ?? null);

        return view('pagos.cierres.crear', [
            'restaurantes' => $this->restaurantes(),
            'datos' => $datos + ['desde' => $ayer, 'hasta' => $ayer],
            'restaurante' => $restaurante,
            'resumen' => $listo ? $cierres->resumen($restaurante, $datos['desde'], $datos['hasta']) : null,
            'referencia' => $listo ? $cierres->referencia($datos['hasta']) : null,
        ]);
    }

    public function store(Request $request, CierresPago $cierres): RedirectResponse
    {
        $datos = $request->validate([
            'restaurante' => ['required', 'integer', 'exists:restaurantes,id'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'tasa' => ['required', 'regex:/^\d{1,10}([.,]\d{1,8})?$/'],
            'avisar_restaurante' => ['nullable', 'boolean'],
        ], ['tasa.required' => 'Escribe la tasa acordada.', 'tasa.regex' => 'La tasa acordada es un número, con hasta 8 decimales. Ej. 52,35']);
        $restaurante = Restaurante::findOrFail($datos['restaurante']);

        try {
            $cierre = $cierres->cerrar($restaurante, $datos['desde'], $datos['hasta'], str_replace(',', '.', $datos['tasa']), $request->boolean('avisar_restaurante'), $request->user());
        } catch (NoSePuedeEmitir $e) {
            return back()->withInput()->withErrors(['cierre' => $e->getMessage()]);
        }

        return redirect()->route('financiero.cierres.index')->with('exito', "Cierre N.º {$cierre->id} de {$restaurante->nombre} ({$cierre->dias()}) hecho. Se enviaron los correos.");
    }

    /** Solo el gerente (R37), con motivo. */
    public function revertir(Request $request, CierrePago $cierre, CierresPago $cierres): RedirectResponse
    {
        $motivo = $request->validate(
            ['motivo' => ['required', 'string', 'min:10', 'max:500']],
            ['motivo.required' => 'Escribe el motivo del reverso.', 'motivo.min' => 'El motivo debe explicar la razón (al menos 10 caracteres).'],
        )['motivo'];

        try {
            $cierres->revertir($cierre, $motivo, $request->user());
        } catch (NoSePuedeEmitir $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return back()->with('exito', "Cierre N.º {$cierre->id} revertido: esos días vuelven a quedar abiertos y se enviaron los correos de corrección.");
    }

    /** El mismo PDF guardado al cerrar (R39). El restaurante solo descarga los suyos vigentes. */
    public function descargar(Request $request, CierrePago $cierre): StreamedResponse
    {
        if ($propio = $this->restauranteDe($request->user())) {
            abort_unless($cierre->restaurante_id === $propio->id && $cierre->vigente(), 404);
        }

        abort_unless($cierre->archivo && Storage::disk('local')->exists($cierre->archivo), 404);

        return Storage::disk('local')->download($cierre->archivo, $cierre->nombreArchivo(), ['Content-Type' => 'application/pdf']);
    }

    /** Ajustes de cuadre del financiero (R38). */
    public function ajustes(Request $request): View
    {
        return view('pagos.ajustes', [
            'restaurantes' => $this->restaurantes(),
            'hoy' => CarbonImmutable::today()->toDateString(),
            'ajustes' => Ajuste::with(['restaurante', 'creador', 'cierre', 'periodo'])->latest('id')->paginate(20),
        ]);
    }

    public function ajustar(Request $request, CierresPago $cierres): RedirectResponse
    {
        $datos = $request->validate([
            'restaurante' => ['required', 'integer', 'exists:restaurantes,id'],
            'dia' => ['required', 'date_format:Y-m-d'],
            'monto' => ['required', 'regex:/^-?\d{1,8}([.,]\d{1,2})?$/', 'not_regex:/^-?0+([.,]0+)?$/'],
            'motivo' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'monto.regex' => 'El monto es en USD, con hasta 2 decimales; negativo para descontar. Ej. -12,50',
            'monto.not_regex' => 'El monto no puede ser cero.',
            'motivo.required' => 'Escribe el motivo del ajuste.',
            'motivo.min' => 'El motivo debe explicar la razón (al menos 10 caracteres).',
        ]);
        $restaurante = Restaurante::findOrFail($datos['restaurante']);

        try {
            $ajuste = $cierres->ajustar($restaurante, $datos['dia'], str_replace(',', '.', $datos['monto']), $datos['motivo'], $request->user());
        } catch (NoSePuedeEmitir $e) {
            return back()->withInput()->withErrors(['ajuste' => $e->getMessage()]);
        }

        return back()->with('exito', "Ajuste de USD {$ajuste->monto_usd} a {$restaurante->nombre} del {$ajuste->dia->format('d/m/Y')} registrado. Se avisó al gerente.");
    }

    private function restaurantes()
    {
        return Restaurante::where('hotel_id', Hotel::actual()?->id)->orderByDesc('activo')->orderBy('nombre')->get(['id', 'nombre', 'activo']);
    }

    private function restauranteDe(User $usuario): ?Restaurante
    {
        return $usuario->rol === User::ADMIN_RESTAURANTE ? ($usuario->restaurante ?? abort(403)) : null;
    }

    private function ruta(Request $request): string
    {
        return match (true) {
            $request->routeIs('gerente.*') => 'gerente',
            $request->routeIs('restaurante.*') => 'restaurante',
            default => 'financiero',
        };
    }
}
