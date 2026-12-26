<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ComidaRequest;
use App\Models\Hotel;
use App\Models\Producto;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgIncompleto;
use App\Support\Icg\IcgNoDisponible;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Comidas a la venta. Cambiar el precio de venta o el costo base cierra la versión
 * vigente y crea otra con el mismo código: las tarjetas ya vendidas conservan su precio.
 */
class ComidaController extends Controller
{
    private const POR_PAGINA = 15;

    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'tipo' => ['nullable', Rule::in(Producto::tipos())],
            'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
        ]);

        $comidas = Producto::vigentes()
            ->when($filtros['buscar'] ?? null, fn ($q, $texto) => $q->where(fn ($q) => $q
                ->where('nombre', 'like', '%'.addcslashes($texto, '%_\\').'%')
                ->orWhere('codigo', 'like', '%'.addcslashes($texto, '%_\\').'%')))
            ->when($filtros['tipo'] ?? null, fn ($q, $tipo) => $q->where('tipo', $tipo))
            ->when($filtros['estado'] ?? null, fn ($q, $estado) => $q->where('activo', $estado === 'activo'))
            ->orderBy('tipo')
            ->orderBy('nombre')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        return view('admin.comidas.index', ['comidas' => $comidas, 'filtros' => $filtros]);
    }

    /** Buscador del artículo del ICG (Fase 4.7). Con el ICG caído responde 503 y el formulario lo avisa. */
    public function articulos(Request $request, IcgGateway $icg): JsonResponse
    {
        $buscar = (string) $request->validate(['buscar' => ['nullable', 'string', 'max:60']])['buscar'];

        if (mb_strlen(trim($buscar)) < 2) {
            return response()->json(['articulos' => []]);
        }

        try {
            return response()->json(['articulos' => array_map(fn ($a) => $a->aArreglo(), $icg->articulos($buscar))]);
        } catch (IcgIncompleto $e) {
            return response()->json(['mensaje' => $e->getMessage()], 503);
        } catch (IcgNoDisponible) {
            return response()->json(['mensaje' => 'El ICG no responde: no se pueden buscar artículos ahora.'], 503);
        }
    }

    public function create(): View
    {
        return view('admin.comidas.formulario', ['comida' => new Producto(['tipo' => Producto::DESAYUNO, 'activo' => true])]);
    }

    public function store(ComidaRequest $request): RedirectResponse
    {
        $comida = Hotel::actual()->productos()->create([...$request->datos(), 'version' => 1]);

        return redirect()->route('admin.comidas.index')->with('exito', "Se creó \"{$comida->nombre}\".");
    }

    public function edit(int $comida): View
    {
        return view('admin.comidas.formulario', ['comida' => Producto::vigentes()->findOrFail($comida)]);
    }

    public function update(ComidaRequest $request, int $comida): RedirectResponse
    {
        $datos = $request->datos();

        $resultado = DB::transaction(function () use ($comida, $datos) {
            $vigente = Producto::vigentes()->lockForUpdate()->findOrFail($comida);
            $vigente->fill($datos);

            if (! $vigente->isDirty(['precio_venta_usd', 'costo_base_usd'])) {
                $vigente->save();

                return $vigente;
            }

            $nueva = $vigente->replicate(['cerrado_en', 'codigo_abierto', 'icg_abierto']);
            $nueva->version = $vigente->getOriginal('version') + 1;

            $vigente->refresh()->update(['cerrado_en' => now()]);
            $nueva->save();

            return $nueva;
        });

        $mensaje = $resultado->id === $comida
            ? 'Cambios guardados.'
            : "Se creó la versión {$resultado->version}. Las tarjetas ya vendidas conservan el precio anterior.";

        return redirect()->route('admin.comidas.index')->with('exito', $mensaje);
    }
}
