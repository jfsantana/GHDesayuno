<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RestauranteRequest;
use App\Models\Hotel;
use App\Models\Producto;
use App\Models\Restaurante;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RestauranteController extends Controller
{
    private const POR_PAGINA = 15;

    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
        ]);

        $restaurantes = Restaurante::withCount('usuarios')
            ->when($filtros['buscar'] ?? null, fn ($q, $texto) => $q->where(fn ($q) => $q
                ->where('nombre', 'like', '%'.addcslashes($texto, '%_\\').'%')
                ->orWhere('empresa', 'like', '%'.addcslashes($texto, '%_\\').'%')
                ->orWhere('rif', 'like', '%'.addcslashes($texto, '%_\\').'%')))
            ->when($filtros['estado'] ?? null, fn ($q, $estado) => $q->where('activo', $estado === 'activo'))
            ->orderBy('nombre')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        return view('admin.restaurantes.index', ['restaurantes' => $restaurantes, 'filtros' => $filtros]);
    }

    public function create(): View
    {
        return view('admin.restaurantes.formulario', ['restaurante' => new Restaurante(['activo' => true])]);
    }

    public function store(RestauranteRequest $request): RedirectResponse
    {
        $restaurante = Hotel::actual()->restaurantes()->create($request->datos());

        return redirect()->route('admin.restaurantes.index')->with('exito', "Se creó \"{$restaurante->nombre}\".");
    }

    public function edit(Restaurante $restaurante): View
    {
        return view('admin.restaurantes.formulario', ['restaurante' => $restaurante]);
    }

    public function update(RestauranteRequest $request, Restaurante $restaurante): RedirectResponse
    {
        $restaurante->fill($request->datos());
        $desactivado = $restaurante->isDirty('activo') && ! $restaurante->activo;
        $restaurante->save();

        // Su personal deja de poder entrar: se cierran sus sesiones abiertas.
        if ($desactivado) {
            $restaurante->usuarios->each->cerrarSesiones();
        }

        return redirect()->route('admin.restaurantes.index')->with('exito', 'Cambios guardados.');
    }

    /** Costo que se le paga a este restaurante por cada comida a la venta. */
    public function costos(Restaurante $restaurante): View
    {
        return view('admin.restaurantes.costos', [
            'restaurante' => $restaurante,
            'comidas' => $this->comidas()->paginate(self::POR_PAGINA),
            'propios' => $this->costosPropios($restaurante),
        ]);
    }

    public function guardarCostos(Request $request, Restaurante $restaurante): RedirectResponse
    {
        // Solo las comidas de la página enviada; las demás no se tocan.
        $codigos = array_keys(array_filter((array) $request->input('costos', []), fn ($valor) => is_string($valor) || $valor === null));
        $comidas = $this->comidas()->whereIn('codigo', $codigos)->get();

        foreach ($comidas as $comida) {
            $this->normalizarCampo($request, "costos.{$comida->codigo}");
        }

        $reglas = $comidas->mapWithKeys(fn (Producto $comida) => [
            "costos.{$comida->codigo}" => ['nullable', 'numeric', 'min:0', 'max:'.$comida->precio_venta_usd, 'decimal:0,2'],
        ])->all();

        $mensajes = $comidas->mapWithKeys(fn (Producto $comida) => [
            "costos.{$comida->codigo}.max" => "El costo de \"{$comida->nombre}\" no puede ser mayor que su precio de venta ({$comida->precio_venta_usd} USD).",
            "costos.{$comida->codigo}.min" => "El costo de \"{$comida->nombre}\" no puede ser negativo.",
            "costos.{$comida->codigo}.numeric" => "El costo de \"{$comida->nombre}\" debe ser un número.",
            "costos.{$comida->codigo}.decimal" => "El costo de \"{$comida->nombre}\" admite hasta 2 decimales.",
        ])->all();

        $valores = $request->validate($reglas, $mensajes)['costos'] ?? [];
        $propios = $this->costosPropios($restaurante);
        $cambios = 0;

        DB::transaction(function () use ($comidas, $valores, $propios, $restaurante, $request, &$cambios) {
            foreach ($comidas as $comida) {
                $nuevo = $valores[$comida->codigo] ?? null;
                $actual = $propios->get($comida->codigo);

                if (($nuevo === null || $nuevo === '') && ! $actual) {
                    continue;
                }

                if ($actual && $nuevo !== null && $nuevo !== '' && bccomp((string) $actual->costo_usd, (string) $nuevo, 2) === 0) {
                    continue;
                }

                // Nunca se modifica un costo: se cierra y, si hay valor, se abre uno nuevo.
                $actual?->update(['cerrado_en' => now()]);

                if ($nuevo !== null && $nuevo !== '') {
                    $restaurante->costos()->create([
                        'producto_codigo' => $comida->codigo,
                        'costo_usd' => $nuevo,
                        'vigente_desde' => now(),
                        'creado_por' => $request->user()->id,
                    ]);
                }

                $cambios++;
            }
        });

        return redirect()->route('admin.restaurantes.costos', [$restaurante, 'page' => $request->integer('page') ?: null])
            ->with('exito', $cambios ? 'Costos guardados. Las entregas anteriores conservan su costo.' : 'No hubo cambios.');
    }

    private function comidas()
    {
        return Producto::vigentes()->where('activo', true)->orderBy('tipo')->orderBy('nombre');
    }

    private function costosPropios(Restaurante $restaurante)
    {
        return $restaurante->costos()->whereNull('cerrado_en')->get()->keyBy('producto_codigo');
    }

    private function normalizarCampo(Request $request, string $campo): void
    {
        $valor = data_get($request->input(), $campo);

        if (is_string($valor) && preg_match('/^\s*(\d+),(\d{1,2})\s*\z/', $valor, $partes)) {
            $todos = $request->input();
            data_set($todos, $campo, "{$partes[1]}.{$partes[2]}");
            $request->merge($todos);
        }
    }
}
