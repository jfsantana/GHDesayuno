<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Producto;
use App\Models\Restaurante;
use App\Models\User;
use Illuminate\View\View;

/** Resumen del hotel. El tablero de indicadores llega en la fase 3.3. */
class PanelController extends Controller
{
    public function __invoke(): View
    {
        $hotel = Hotel::actual() ?? abort(404);

        return view('admin.panel', [
            'periodo' => Periodo::actual($hotel),
            'restaurantes' => Restaurante::where('activo', true)->count(),
            'comidas' => Producto::vigentes()->where('activo', true)->count(),
            'usuarios' => User::delHotel()->where('activo', true)->count(),
            'sinCorreoGerente' => blank($hotel->correo_gerente),
        ]);
    }
}
