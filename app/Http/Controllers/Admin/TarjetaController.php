<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\LoteTarjetasRequest;
use App\Models\Evento;
use App\Support\LoteTarjetas;
use App\Support\Marca;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Tarjetas QR del evento activo. */
class TarjetaController extends AdminController
{
    public const POR_HOJA = 10;

    public function index(): View
    {
        $evento = $this->empresa()->eventoActivo;

        if (! $evento) {
            return view('admin.tarjetas.index', ['evento' => null]);
        }

        $conteo = $evento->tarjetas()->toBase()
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');

        $ultimoLote = $this->momentoUltimoLote($evento);

        return view('admin.tarjetas.index', [
            'evento' => $evento,
            'conteo' => collect(['virgen', 'activa', 'completada', 'anulada'])
                ->mapWithKeys(fn (string $estado) => [$estado => (int) ($conteo[$estado] ?? 0)]),
            'ultimoLote' => $ultimoLote ? Carbon::parse($ultimoLote) : null,
            'virgenesUltimoLote' => $ultimoLote
                ? $evento->tarjetas()->where('estado', 'virgen')->where('created_at', $ultimoLote)->count()
                : 0,
        ]);
    }

    public function generar(LoteTarjetasRequest $request): RedirectResponse
    {
        $creadas = LoteTarjetas::generar($this->eventoActivo(), (int) $request->validated('cantidad'));

        return redirect()->route('admin.tarjetas.index')
            ->with('exito', $creadas === 1 ? 'Se generó 1 tarjeta.' : "Se generaron {$creadas} tarjetas.");
    }

    /** Hoja Carta lista para imprimir. Solo salen tarjetas vírgenes. */
    public function imprimir(Request $request): View
    {
        $evento = $this->eventoActivo();
        $lote = $request->query('lote') === 'todas' ? 'todas' : 'ultimo';

        $consulta = $evento->tarjetas()->where('estado', 'virgen');

        if ($lote === 'ultimo') {
            $consulta->where('created_at', $this->momentoUltimoLote($evento));
        }

        $tarjetas = $consulta->orderBy('created_at')->orderBy('codigo')->get(['codigo']);

        return view('admin.tarjetas.imprimir', [
            'evento' => $evento,
            'marca' => Marca::de($this->empresa()),
            'lote' => $lote,
            'total' => $tarjetas->count(),
            'hojas' => $tarjetas->chunk(self::POR_HOJA),
            'avisoDireccion' => $this->avisoDireccion($request),
        ]);
    }

    /**
     * Cada QR lleva la dirección desde la que se imprime. Avisa antes de gastar papel
     * en tarjetas que los clientes no podrían abrir.
     */
    private function avisoDireccion(Request $request): ?string
    {
        $host = trim($request->getHost(), '[]');
        $esIp = filter_var($host, FILTER_VALIDATE_IP) !== false;

        return match (true) {
            $host === 'localhost' || str_starts_with($host, '127.') || $host === '::1' => '¡Atención! Es una dirección de este equipo: los celulares de los clientes no podrán abrirla. Para las tarjetas del evento, imprime desde el sitio publicado.',
            ($esIp && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false) || str_ends_with($host, '.test') || str_ends_with($host, '.local') => '¡Atención! Es una dirección de red local: solo funcionará en la misma red Wi-Fi. Para las tarjetas del evento, imprime desde el sitio publicado.',
            ! $request->isSecure() => '¡Atención! La dirección no usa HTTPS. Para las tarjetas del evento, entra con https:// antes de imprimir.',
            default => null,
        };
    }

    private function momentoUltimoLote(Evento $evento): ?string
    {
        return $evento->tarjetas()->max('created_at');
    }
}
