<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ProductoRequest;
use App\Models\Evento;
use App\Models\Producto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Productos del evento activo. */
class ProductoController extends AdminController
{
    private const POR_PAGINA = 12;

    /** Última página del listado visitada, para volver a ella tras guardar o eliminar. */
    private const LISTADO = 'productos.listado';

    public function index(Request $request): View|RedirectResponse
    {
        $evento = $this->empresa()->eventoActivo;
        $categorias = $this->empresa()->categorias()->enOrden()->get();

        $buscar = trim((string) $request->string('buscar'));
        // '' = todas, 'sin' = sin categoría, o el id de una categoría de esta empresa.
        $categoria = (string) $request->string('categoria');

        if ($categoria !== 'sin' && ! $categorias->contains('id', (int) $categoria)) {
            $categoria = '';
        }

        $productos = $evento ? $this->listado($evento, $buscar, $categoria) : null;

        // Si se borró lo último de la página, se muestra la anterior.
        if ($productos && $productos->isEmpty() && $productos->currentPage() > 1) {
            return redirect($productos->url($productos->lastPage()));
        }

        $request->session()->put(self::LISTADO, $request->fullUrl());

        return view('admin.productos.index', [
            'evento' => $evento,
            'hayPuestos' => (bool) $evento?->puestos()->exists(),
            'productos' => $productos,
            'categorias' => $categorias,
            'buscar' => $buscar,
            'categoria' => $categoria,
            'total' => $evento?->productos()->count() ?? 0,
            'sinCategoria' => $evento?->productos()->whereNull('categoria_id')->count() ?? 0,
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->eventoActivo()->puestos()->exists()) {
            return redirect()->route('admin.puestos.create')
                ->with('aviso', 'Crea primero un puesto: cada producto se retira en uno.');
        }

        return $this->formulario(new Producto(['activo' => true]));
    }

    public function store(ProductoRequest $request): RedirectResponse
    {
        $producto = $this->eventoActivo()->productos()->create($request->datos());

        return $this->volver()->with('exito', "Se creó \"{$producto->nombre}\".");
    }

    public function edit(int $producto): View
    {
        return $this->formulario($this->buscar($producto));
    }

    public function update(ProductoRequest $request, int $producto): RedirectResponse
    {
        $this->buscar($producto)->update($request->datos());

        return $this->volver()->with('exito', 'Cambios guardados.');
    }

    public function destroy(int $producto): RedirectResponse
    {
        $producto = $this->buscar($producto);

        if ($producto->ventaItems()->exists()) {
            return back()->with('aviso', "\"{$producto->nombre}\" ya tiene ventas y no se puede eliminar. Puedes desactivarlo.");
        }

        $producto->delete();

        return $this->volver()->with('exito', 'Producto eliminado.');
    }

    /** Ordenados como las categorías (los que no tienen, al final) y luego por nombre. */
    private function listado(Evento $evento, string $buscar, string $categoria): LengthAwarePaginator
    {
        $consulta = $evento->productos()
            ->with(['puesto', 'categoria'])
            ->leftJoin('categorias', 'categorias.id', '=', 'productos.categoria_id')
            ->select('productos.*');

        if ($categoria === 'sin') {
            $consulta->whereNull('productos.categoria_id');
        } elseif ($categoria !== '') {
            $consulta->where('productos.categoria_id', (int) $categoria);
        }

        if ($buscar !== '') {
            // Mayúsculas y acentos los ignora la base de datos.
            $consulta->whereRaw("productos.nombre like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $buscar).'%']);
        }

        return $consulta
            ->orderByRaw('productos.categoria_id is null')
            ->orderBy('categorias.orden')
            ->orderBy('categorias.nombre')
            ->orderBy('productos.nombre')
            ->orderBy('productos.id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();
    }

    private function volver(): RedirectResponse
    {
        return redirect(session(self::LISTADO, route('admin.productos.index')));
    }

    private function formulario(Producto $producto): View
    {
        return view('admin.productos.formulario', [
            'evento' => $this->eventoActivo(),
            'puestos' => $this->eventoActivo()->puestos()->orderBy('nombre')->get(),
            'categorias' => $this->empresa()->categorias()->enOrden()->get(),
            'producto' => $producto,
            'listado' => session(self::LISTADO, route('admin.productos.index')),
        ]);
    }

    private function buscar(int $id): Producto
    {
        return $this->eventoActivo()->productos()->findOrFail($id);
    }
}
