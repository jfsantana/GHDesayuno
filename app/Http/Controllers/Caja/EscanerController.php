<?php

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Producto;
use App\Models\Tarjeta;
use App\Support\Entregas\Entrega;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pantalla del cajero (SPEC §5.1): lee la tarjeta y entrega desayunos en su restaurante. */
class EscanerController extends Controller
{
    public function index(Request $request): View
    {
        $hotel = Hotel::actual();

        return view('caja.escaner', [
            'restaurante' => $request->user()->restaurante,
            'datos' => [
                'alfabeto' => Tarjeta::ALFABETO_CODIGO,
                'librerias' => ['escaner' => config('librerias.escaner')],
                'urls' => ['leer' => route('caja.leer'), 'entregar' => route('caja.entregar'), 'acceso' => route('login')],
                'horario' => $hotel?->horarioDesayuno(),
                'horarios' => collect(Producto::tipos(soloActivos: true))->mapWithKeys(fn ($t) => [$t => $hotel?->textoHorario($t)])->filter()->all(),
            ],
        ]);
    }

    public function leer(Request $request, Entrega $entrega): JsonResponse
    {
        $datos = $request->validate(['lectura' => ['required', 'string', 'max:300']], ['lectura.required' => 'Lee el QR o escribe el código de la tarjeta.']);

        if ($sinRestaurante = $this->sinRestaurante($request)) {
            return $sinRestaurante;
        }

        return response()->json($entrega->leer($datos['lectura'], $request->user())->aArreglo());
    }

    public function entregar(Request $request, Entrega $entrega): JsonResponse
    {
        // Fase 4.8: "cantidades" por tipo de comida (la caja elige); "cantidad" sola sigue valiendo.
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:300'],
            'cantidad' => ['required_without:cantidades', 'integer', 'min:1', 'max:50'],
            'cantidades' => ['required_without:cantidad', 'array:'.implode(',', Producto::tipos())],
            'cantidades.*' => ['integer', 'min:0', 'max:50'],
            'operacion' => ['required', 'uuid'],
        ], ['cantidades.array' => 'Tipo de comida desconocido.']);

        if ($sinRestaurante = $this->sinRestaurante($request)) {
            return $sinRestaurante;
        }

        $cantidad = isset($datos['cantidades']) ? array_map('intval', $datos['cantidades']) : (int) $datos['cantidad'];
        $lectura = $entrega->entregar($datos['codigo'], $cantidad, strtolower($datos['operacion']), $request->user());

        return response()->json($lectura->aArreglo());
    }

    /** Solo entrega quien tiene restaurante: el consumo se le paga a ese restaurante. */
    private function sinRestaurante(Request $request): ?JsonResponse
    {
        return $request->user()->restaurante_id ? null
            : response()->json(['ok' => false, 'mensaje' => 'Tu usuario no tiene restaurante asignado: no puede entregar.'], 403);
    }
}
