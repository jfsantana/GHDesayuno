<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UsuarioRequest;
use App\Models\Restaurante;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Usuarios del hotel. El de soporte (admin_all) nunca aparece ni se puede editar. */
class UsuarioController extends Controller
{
    private const POR_PAGINA = 15;

    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'rol' => ['nullable', Rule::in(User::rolesDelHotel())],
            'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
        ]);

        $usuarios = User::delHotel()
            ->with('restaurante')
            ->when($filtros['buscar'] ?? null, fn ($q, $texto) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.addcslashes($texto, '%_\\').'%')
                ->orWhere('usuario', 'like', '%'.addcslashes($texto, '%_\\').'%')))
            ->when($filtros['rol'] ?? null, fn ($q, $rol) => $q->where('rol', $rol))
            ->when($filtros['estado'] ?? null, fn ($q, $estado) => $q->where('activo', $estado === 'activo'))
            ->orderBy('name')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        return view('admin.usuarios.index', ['usuarios' => $usuarios, 'filtros' => $filtros]);
    }

    public function create(): View
    {
        return $this->formulario(new User(['rol' => User::RECEPCIONISTA, 'activo' => true]));
    }

    public function store(UsuarioRequest $request): RedirectResponse
    {
        $usuario = User::create($request->datos());

        return redirect()->route('admin.usuarios.index')->with('exito', "Se creó el usuario \"{$usuario->usuario}\".");
    }

    public function edit(int $usuario): View
    {
        return $this->formulario(User::delHotel()->findOrFail($usuario));
    }

    public function update(UsuarioRequest $request, int $usuario): RedirectResponse
    {
        $usuario = User::delHotel()->findOrFail($usuario);
        $usuario->fill($request->datos());
        $revocarAccesos = $usuario->isDirty(['password', 'activo', 'rol', 'restaurante_id']) && ! $usuario->is($request->user());
        $usuario->save();

        if ($revocarAccesos) {
            $usuario->cerrarSesiones();
        }

        return redirect()->route('admin.usuarios.index')->with('exito', 'Cambios guardados.');
    }

    private function formulario(User $usuario): View
    {
        $restaurantes = Restaurante::where('activo', true)
            ->orWhere('id', $usuario->restaurante_id)
            ->orderBy('nombre')
            ->get();

        return view('admin.usuarios.formulario', [
            'usuario' => $usuario,
            'restaurantes' => $restaurantes,
            'esPropio' => $usuario->is(request()->user()),
        ]);
    }
}
