<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Auditoría de consulta para el administrador (DECISIONES §2.24): paginada y con filtro por acción. */
class AuditoriaController extends Controller
{
    public function index(Request $request): View
    {
        $accion = $request->validate(['accion' => ['nullable', 'string', 'max:60']])['accion'] ?? null;

        return view('admin.auditoria.index', [
            'accion' => $accion,
            'acciones' => Auditoria::query()->distinct()->orderBy('accion')->pluck('accion'),
            'registros' => Auditoria::with('usuario')->when($accion, fn ($q) => $q->where('accion', $accion))
                ->latest('momento')->latest('id')->paginate(25)->withQueryString(),
        ]);
    }
}
