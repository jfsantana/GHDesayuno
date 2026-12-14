<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmpresaRequest;
use App\Models\Empresa;
use App\Support\EmpresaDeTrabajo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * El superadmin gestiona todas las iglesias; el admin solo edita la suya.
 * Crear, eliminar y elegir están restringidos al superadmin en las rutas.
 */
class EmpresaController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()->rol !== 'superadmin') {
            return redirect()->route('admin.empresas.edit', $request->user()->empresa_id);
        }

        return view('admin.empresas.index', [
            'empresas' => Empresa::withCount(['eventos', 'usuarios'])->orderBy('nombre')->get(),
            'elegida' => EmpresaDeTrabajo::para($request),
        ]);
    }

    public function create(): View
    {
        return view('admin.empresas.formulario', [
            'empresa' => new Empresa(['color_primario' => '#1D4ED8', 'color_secundario' => '#F59E0B', 'activo' => true]),
        ]);
    }

    public function store(EmpresaRequest $request): RedirectResponse
    {
        $empresa = new Empresa;
        $this->guardar($empresa, $request);
        EmpresaDeTrabajo::elegir($request, $empresa);

        return redirect()->route('admin.empresas.index')
            ->with('exito', "Se creó \"{$empresa->nombre}\" y ahora la estás administrando.");
    }

    public function edit(Request $request, int $empresa): View
    {
        return view('admin.empresas.formulario', ['empresa' => $this->autorizada($request, $empresa)]);
    }

    public function update(EmpresaRequest $request, int $empresa): RedirectResponse
    {
        $empresa = $this->autorizada($request, $empresa);
        $this->guardar($empresa, $request);

        return redirect()->route('admin.empresas.edit', $empresa)->with('exito', 'Cambios guardados.');
    }

    public function destroy(int $empresa): RedirectResponse
    {
        $empresa = Empresa::findOrFail($empresa);

        if ($empresa->eventos()->exists() || $empresa->usuarios()->exists()) {
            return back()->with('aviso', "\"{$empresa->nombre}\" tiene eventos o usuarios y no se puede eliminar. Puedes desactivarla.");
        }

        $empresa->delete();
        $this->borrarLogo($empresa->logo_url);

        return redirect()->route('admin.empresas.index')->with('exito', 'Iglesia eliminada.');
    }

    public function seleccionar(Request $request, int $empresa): RedirectResponse
    {
        $empresa = Empresa::findOrFail($empresa);
        EmpresaDeTrabajo::elegir($request, $empresa);

        return redirect()->route('admin.dashboard')->with('exito', "Ahora administras \"{$empresa->nombre}\".");
    }

    /** Para un admin, cualquier otra empresa se comporta como inexistente. */
    private function autorizada(Request $request, int $id): Empresa
    {
        abort_if($request->user()->rol !== 'superadmin' && $request->user()->empresa_id !== $id, 404);

        return Empresa::findOrFail($id);
    }

    private function guardar(Empresa $empresa, EmpresaRequest $request): void
    {
        $datos = $request->safe()->except(['logo', 'quitar_logo']);

        if ($request->user()->rol === 'superadmin') {
            $datos['activo'] = $request->boolean('activo');
            $datos['slug'] = ($datos['slug'] ?? null) ?: $this->slugLibre($datos['nombre']);
        }

        $anterior = $empresa->logo_url;

        if ($request->hasFile('logo')) {
            $datos['logo_url'] = $request->file('logo')->store('logos', 'public') ?: abort(500, 'No se pudo guardar el logo.');
        } elseif ($request->boolean('quitar_logo')) {
            $datos['logo_url'] = null;
        }

        $empresa->fill($datos)->save();

        // El archivo anterior se borra solo cuando el cambio ya quedó guardado.
        if ($anterior !== $empresa->logo_url) {
            $this->borrarLogo($anterior);
        }
    }

    private function borrarLogo(?string $ruta): void
    {
        if ($ruta && Str::startsWith($ruta, 'logos/')) {
            Storage::disk('public')->delete($ruta);
        }
    }

    private function slugLibre(string $nombre): string
    {
        $base = Str::slug($nombre) ?: 'iglesia';
        $slug = $base;

        for ($i = 2; Empresa::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
