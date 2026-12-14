<?php

namespace App\Http\Controllers;

use App\Exceptions\OperacionRechazada;
use App\Http\Requests\EntregarRequest;
use App\Models\Empresa;
use App\Models\Evento;
use App\Models\Puesto;
use App\Models\Tarjeta;
use App\Support\Despacho;
use App\Support\ReglasTarjeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Despacho. Un voluntario opera solo su puesto; admin y superadmin eligen cuál
 * del evento activo quieren operar.
 */
class PuestoController extends Controller
{
    public function index(Request $request): View
    {
        $usuario = $request->user();
        $evento = $this->empresa($request)->eventoActivo;
        $puedeElegir = $usuario->rol !== 'puesto';

        $puestos = $puedeElegir && $evento
            ? $evento->puestos()->where('activo', true)->orderBy('nombre')->get()
            : collect();

        // Con un solo puesto no hay nada que elegir.
        $pedido = $puestos->count() === 1 ? $puestos->first()->id : $request->integer('puesto');

        return view('puesto.index', [
            'evento' => $evento,
            'puesto' => $this->puestoDeTrabajo($request, $evento, $pedido),
            'puedeElegir' => $puedeElegir,
            'puestos' => $puestos,
        ]);
    }

    /** Pedido de una tarjeta desde el puesto actual (JSON). */
    public function consultar(Request $request, Despacho $despacho, string $codigo): JsonResponse
    {
        $limpio = Tarjeta::extraerCodigo($codigo)
            ?? throw new OperacionRechazada('no_existe', 'Ese no es un código de tarjeta válido. Revisa los 6 caracteres.');

        $empresa = $this->empresa($request);
        $puesto = $this->exigirPuesto($request, $empresa, $limpio, $request->integer('puesto'));

        return response()->json(['ok' => true, 'tarjeta' => $despacho->consultar($empresa, $puesto, $limpio)]);
    }

    /** Descuenta lo entregado (JSON). */
    public function entregar(EntregarRequest $request, Despacho $despacho): JsonResponse
    {
        $datos = $request->validated();
        $empresa = $this->empresa($request);
        $puesto = $this->exigirPuesto($request, $empresa, $datos['codigo'], (int) ($datos['puesto_id'] ?? 0));

        return response()->json($despacho->entregar($request->user(), $empresa, $puesto, $datos));
    }

    private function empresa(Request $request): Empresa
    {
        return $request->attributes->get('empresa');
    }

    private function puestoDeTrabajo(Request $request, ?Evento $evento, int $pedido): ?Puesto
    {
        $usuario = $request->user();
        $id = $usuario->rol === 'puesto' ? $usuario->puesto_id : $pedido;

        return $evento && $id ? $evento->puestos()->where('activo', true)->find($id) : null;
    }

    private function exigirPuesto(Request $request, Empresa $empresa, string $codigo, int $pedido): Puesto
    {
        $puesto = $this->puestoDeTrabajo($request, $empresa->eventoActivo()->first(), $pedido);

        if ($puesto) {
            return $puesto;
        }

        // Sin puesto utilizable, un problema de la propia tarjeta (p. ej. vencida) es lo más útil de saber.
        ReglasTarjeta::exigirEventoVigente($empresa, ReglasTarjeta::buscar($empresa, $codigo));

        throw new OperacionRechazada('sin_puesto', $request->user()->rol === 'puesto'
            ? 'No tienes un puesto asignado en el evento activo. Avisa al administrador.'
            : 'Elige un puesto del evento activo.');
    }
}
