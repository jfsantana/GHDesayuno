<?php

namespace App\Http\Controllers;

use App\Models\Tarjeta;
use App\Models\VentaItem;
use App\Support\Marca;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Consulta pública del cliente (sin iniciar sesión, solo lectura).
 */
class ConsultaTarjetaController extends Controller
{
    /**
     * Códigos inexistentes permitidos por minuto y conexión. Solo cuentan los fallos:
     * escanear tarjetas reales no se limita, aunque muchos compartan el mismo Wi-Fi.
     */
    private const FALLOS_POR_MINUTO = 30;

    public function __invoke(Request $request, string $codigo): Response
    {
        $limite = 'consulta-tarjeta:'.$request->ip();

        abort_if(RateLimiter::tooManyAttempts($limite, self::FALLOS_POR_MINUTO), 429);

        $codigo = Tarjeta::normalizarCodigo($codigo);
        $tarjeta = Tarjeta::esCodigoValido($codigo)
            ? Tarjeta::with(['evento.empresa', 'ventaItems.producto.puesto'])->find($codigo)
            : null;

        if (! $tarjeta) {
            RateLimiter::hit($limite);

            return $this->pagina(['marca' => Marca::actual($request), 'tarjeta' => null], 404);
        }

        // Lo pendiente primero y agrupado por puesto, que es lo que el cliente necesita saber.
        $items = $tarjeta->ventaItems->sortBy(fn (VentaItem $item) => [
            $item->cantidadPendiente() === 0,
            $item->producto->puesto->nombre,
            $item->producto->nombre,
        ])->values();

        $comprado = $items->sum('cantidad_comprada');
        $pendiente = $items->sum(fn (VentaItem $item) => $item->cantidadPendiente());

        return $this->pagina([
            // La marca sale de la tarjeta, no de quién esté mirando ni del dominio.
            'marca' => Marca::de($tarjeta->evento->empresa),
            'tarjeta' => $tarjeta,
            'items' => $items,
            'comprado' => $comprado,
            'retirado' => $comprado - $pendiente,
            'pendiente' => $pendiente,
        ]);
    }

    private function pagina(array $datos, int $estado = 200): Response
    {
        return response()->view('tarjetas.publica', $datos, $estado)->withHeaders([
            // El estado cambia con cada entrega y la dirección es personal.
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
