<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\UsuarioRequest;
use App\Models\Puesto;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Staff de la empresa. Los superadmin no pertenecen a ninguna y nunca aparecen aquí. */
class UsuarioController extends AdminController
{
    public function index(): View
    {
        return view('admin.usuarios.index', [
            'evento' => $this->empresa()->eventoActivo,
            'usuarios' => $this->empresa()->usuarios()->with('puesto')->orderBy('rol')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->formulario(new User(['rol' => 'puesto', 'activo' => true]));
    }

    public function store(UsuarioRequest $request): RedirectResponse
    {
        $usuario = $this->empresa()->usuarios()->create($request->datos());

        return redirect()->route('admin.usuarios.index')->with('exito', "Se creó el usuario \"{$usuario->usuario}\".");
    }

    public function edit(int $usuario): View
    {
        return $this->formulario($this->buscar($usuario));
    }

    public function update(UsuarioRequest $request, int $usuario): RedirectResponse
    {
        $usuario = $this->buscar($usuario);
        $usuario->fill($request->datos());
        $revocarAccesos = $usuario->isDirty(['password', 'activo']) && ! $usuario->is($request->user());
        $usuario->save();

        if ($revocarAccesos) {
            $this->cerrarSesiones($usuario);
        }

        return redirect()->route('admin.usuarios.index')->with('exito', 'Cambios guardados.');
    }

    public function destroy(int $usuario): RedirectResponse
    {
        $usuario = $this->buscar($usuario);

        if ($usuario->is(request()->user())) {
            return back()->with('aviso', 'No puedes eliminar tu propia cuenta.');
        }

        if ($usuario->tarjetasActivadas()->exists() || $usuario->pagos()->exists() || $usuario->entregas()->exists()) {
            return back()->with('aviso', "\"{$usuario->usuario}\" ya registró ventas o entregas y no se puede eliminar. Puedes desactivarlo.");
        }

        $this->cerrarSesiones($usuario);
        $usuario->delete();

        return redirect()->route('admin.usuarios.index')->with('exito', 'Usuario eliminado.');
    }

    private function formulario(User $usuario): View
    {
        $evento = $this->empresa()->eventoActivo;
        $puestos = $evento?->puestos()->where('activo', true)->orderBy('nombre')->get() ?? collect();

        // Si la persona tiene un puesto que no está en la lista, se muestra para no perderlo al guardar.
        if ($usuario->puesto_id && ! $puestos->contains('id', $usuario->puesto_id)) {
            $puestos->push(Puesto::find($usuario->puesto_id));
        }

        return view('admin.usuarios.formulario', [
            'usuario' => $usuario,
            'evento' => $evento,
            'puestos' => $puestos->filter(),
            'esPropio' => $usuario->is(request()->user()),
        ]);
    }

    /** Invalida las sesiones abiertas y la opción "mantener sesión" de esa persona. */
    private function cerrarSesiones(User $usuario): void
    {
        $usuario->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $usuario->id)->delete();
        }
    }

    private function buscar(int $id): User
    {
        return $this->empresa()->usuarios()->whereIn('rol', ['admin', 'caja', 'puesto'])->findOrFail($id);
    }
}
