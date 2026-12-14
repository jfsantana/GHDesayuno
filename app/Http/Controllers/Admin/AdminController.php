<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\Evento;

abstract class AdminController extends Controller
{
    protected function empresa(): Empresa
    {
        return request()->attributes->get('empresa');
    }

    /** Evento activo de la empresa; si no hay, manda a la pantalla de eventos. */
    protected function eventoActivo(): Evento
    {
        return $this->empresa()->eventoActivo ?? abort(
            redirect()->route('admin.eventos.index')->with('aviso', 'Activa un evento para gestionar sus puestos y productos.')
        );
    }
}
