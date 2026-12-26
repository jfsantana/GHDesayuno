<?php

namespace App\Http\Controllers\Tableros;

use App\Http\Controllers\Controller;
use App\Support\Tableros\Proyeccion;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Proyección de comidas para el gerente del hotel: las mismas cantidades por día que ve el restaurante, sin reservas ni nombres. */
class ProyeccionController extends Controller
{
    public function index(Request $request): View
    {
        [$proyeccion, $erroresRango] = Proyeccion::desdeConsulta($request->query('desde'), $request->query('hasta'));

        return view('tableros.proyeccion', [
            'proyeccion' => $proyeccion,
            'proyectadas' => $proyeccion->paginada(),
            'totalProyectado' => $proyeccion->totalRegimen(),
            'erroresRango' => $erroresRango,
        ]);
    }
}
