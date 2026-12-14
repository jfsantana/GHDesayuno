<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\CategoriaRequest;
use App\Models\Categoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Tipos de producto de la empresa. */
class CategoriaController extends AdminController
{
    public function index(): View
    {
        return view('admin.categorias.index', [
            'categorias' => $this->empresa()->categorias()->withCount('productos')->enOrden()->get(),
        ]);
    }

    public function store(CategoriaRequest $request): RedirectResponse
    {
        $categoria = $this->crear($request->validated('nombre'));

        return redirect()->route('admin.categorias.index')->with('exito', "Se creó la categoría «{$categoria->nombre}».");
    }

    /** Crea de una vez las categorías habituales que todavía no existan. */
    public function sugeridas(): RedirectResponse
    {
        DB::transaction(function () {
            foreach (Categoria::SUGERIDAS as $nombre) {
                if (! $this->empresa()->categorias()->where('nombre', $nombre)->exists()) {
                    $this->crear($nombre);
                }
            }
        });

        return redirect()->route('admin.categorias.index')->with('exito', 'Categorías creadas. Puedes renombrarlas o agregar otras.');
    }

    public function edit(int $categoria): View
    {
        return view('admin.categorias.formulario', ['categoria' => $this->buscar($categoria)]);
    }

    public function update(CategoriaRequest $request, int $categoria): RedirectResponse
    {
        $this->buscar($categoria)->update($request->validated());

        return redirect()->route('admin.categorias.index')->with('exito', 'Cambios guardados.');
    }

    public function destroy(int $categoria): RedirectResponse
    {
        $categoria = $this->buscar($categoria);

        if ($categoria->productos()->exists()) {
            return back()->with('aviso', "«{$categoria->nombre}» tiene productos. Cámbialos de categoría antes de eliminarla.");
        }

        $categoria->delete();

        return redirect()->route('admin.categorias.index')->with('exito', 'Categoría eliminada.');
    }

    /** Sube o baja una posición la categoría (`arriba` o `abajo`). */
    public function mover(int $categoria, string $direccion): RedirectResponse
    {
        $categoria = $this->buscar($categoria);

        DB::transaction(function () use ($categoria, $direccion) {
            $lista = $this->empresa()->categorias()->enOrden()->lockForUpdate()->get()->values();
            $actual = $lista->search(fn (Categoria $c) => $c->is($categoria));
            $destino = $actual + ($direccion === 'arriba' ? -1 : 1);

            if ($destino < 0 || $destino >= $lista->count()) {
                return;
            }

            $orden = $lista->all();
            [$orden[$actual], $orden[$destino]] = [$orden[$destino], $orden[$actual]];

            // Se renumera todo para que no queden posiciones repetidas.
            foreach ($orden as $posicion => $fila) {
                $fila->update(['orden' => $posicion + 1]);
            }
        });

        return redirect()->route('admin.categorias.index');
    }

    private function crear(string $nombre): Categoria
    {
        return $this->empresa()->categorias()->create([
            'nombre' => $nombre,
            'orden' => (int) $this->empresa()->categorias()->max('orden') + 1,
        ]);
    }

    private function buscar(int $id): Categoria
    {
        return $this->empresa()->categorias()->findOrFail($id);
    }
}
