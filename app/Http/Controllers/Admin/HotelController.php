<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HotelRequest;
use App\Models\Hotel;
use App\Support\Auditoria\Auditor;
use App\Support\Conexiones;
use App\Support\Entregas\TasaDelDia;
use App\Support\Marca;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Datos del hotel de la instalación. Sin credenciales: esas viven en el .env. */
class HotelController extends Controller
{
    public function edit(TasaDelDia $tasas): View
    {
        $hotel = Hotel::actual() ?? abort(404);

        return view('admin.hotel.formulario', [
            'hotel' => $hotel,
            'logo' => Marca::de($hotel)->logo,
            'conexiones' => Conexiones::estado(),
            'tasa' => $tasa = $tasas->ultima(),
            'diasTasa' => $tasas->diasSinActualizar($tasa),
        ]);
    }

    public function update(HotelRequest $request): RedirectResponse
    {
        $hotel = Hotel::actual() ?? abort(404);
        $datos = $request->safe()->except(['logo', 'quitar_logo']);
        $anterior = $hotel->logo;

        if ($request->hasFile('logo')) {
            $datos['logo'] = $request->file('logo')->store('logos', 'public') ?: abort(500, 'No se pudo guardar el logo.');
        } elseif ($request->boolean('quitar_logo')) {
            $datos['logo'] = null;
        }

        $hotel->fill($datos)->save();

        // El archivo anterior se borra solo cuando el cambio ya quedó guardado.
        if ($anterior !== $hotel->logo && $anterior && Str::startsWith($anterior, 'logos/')) {
            Storage::disk('public')->delete($anterior);
        }

        return redirect()->route('admin.hotel.edit')->with('exito', 'Cambios guardados.');
    }

    public function probarIcg(): RedirectResponse
    {
        $responde = Conexiones::probarIcg();
        Auditor::registrar('ICG_PRUEBA', 'hoteles', Hotel::actual()?->id, despues: ['responde' => $responde]);

        return redirect()->route('admin.hotel.edit')->with(
            $responde ? 'exito' : 'aviso',
            $responde ? 'El ICG responde.' : 'El ICG no responde. Avisa a soporte.',
        );
    }
}
