<?php

namespace App\Console\Commands;

use App\Models\Evento;
use App\Models\Tarjeta;
use App\Models\VentaItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Tarjetas de ejemplo en cada estado para probar la vista pública antes de que exista
 * la caja. Solo para desarrollo. Con --borrar se eliminan.
 */
class TarjetasDemo extends Command
{
    private const CODIGOS = ['NUEVA2', 'ACTVA2', 'CMPTA2', 'ANUDA2'];

    protected $signature = 'tarjetas:demo {--borrar : Elimina las tarjetas de ejemplo}';

    protected $description = 'Crea (o borra) tarjetas de ejemplo para probar la consulta pública';

    public function handle(): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Este comando es solo para pruebas y no se ejecuta en producción.');

            return self::FAILURE;
        }

        if ($this->option('borrar')) {
            DB::transaction(fn () => $this->borrar());
            $this->info('Tarjetas de ejemplo eliminadas.');

            return self::SUCCESS;
        }

        $evento = Evento::where('activo', true)->whereHas('productos')->orderBy('id')->first();

        if (! $evento) {
            $this->error('Se necesita un evento activo con productos.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($evento) {
            $this->borrar();

            // Un producto de cada puesto, hasta tres.
            $productos = $evento->productos()->orderBy('puesto_id')->orderBy('id')->get()->unique('puesto_id')->take(3)->values();

            // código => [estado, comprador, [[comprado, retirado], ...]]
            $ejemplos = [
                'NUEVA2' => ['virgen', null, []],
                'ACTVA2' => ['activa', 'María Fernanda Rojas', [[2, 1], [3, 0], [1, 1]]],
                'CMPTA2' => ['completada', 'José Pérez', [[1, 1], [2, 2]]],
                'ANUDA2' => ['anulada', 'Tarjeta Anulada', []],
            ];

            foreach ($ejemplos as $codigo => [$estado, $comprador, $cantidades]) {
                // Fecha antigua para que no cuenten como "último lote" al imprimir.
                Tarjeta::insert([
                    'codigo' => $codigo,
                    'evento_id' => $evento->id,
                    'estado' => $estado,
                    'nombre_cliente' => $comprador,
                    'activado_en' => $comprador ? now() : null,
                    'created_at' => '2000-01-01 00:00:00',
                    'updated_at' => now(),
                ]);

                foreach ($cantidades as $i => [$comprado, $retirado]) {
                    if ($producto = $productos->get($i)) {
                        VentaItem::create([
                            'tarjeta_codigo' => $codigo,
                            'producto_id' => $producto->id,
                            'cantidad_comprada' => $comprado,
                            'cantidad_retirada' => $retirado,
                            'precio_unitario' => $producto->precio,
                        ]);
                    }
                }
            }
        });

        $this->table(['Estado', 'Dirección'], array_map(
            fn (string $codigo) => [Tarjeta::find($codigo)->etiquetaEstado(), url("/t/{$codigo}")],
            self::CODIGOS,
        ));
        $this->line('Para borrarlas: php artisan tarjetas:demo --borrar');

        return self::SUCCESS;
    }

    private function borrar(): void
    {
        $items = VentaItem::whereIn('tarjeta_codigo', self::CODIGOS);

        DB::table('entregas_log')->whereIn('venta_item_id', $items->clone()->pluck('id'))->delete();
        $items->delete();
        DB::table('pagos')->whereIn('tarjeta_codigo', self::CODIGOS)->delete();
        Tarjeta::whereIn('codigo', self::CODIGOS)->delete();
    }
}
