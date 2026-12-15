<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una unidad entregada. El cobro del restaurante usa costo_usd y costo_bs. */
class Consumo extends Model
{
    public const ESCANEO = 'ESCANEO';

    public const CONTINGENCIA = 'CONTINGENCIA';

    public const APROBADO = 'APROBADO';

    public const PENDIENTE = 'PENDIENTE';

    public const RECHAZADO = 'RECHAZADO';

    protected $fillable = [
        'tarjeta_linea_id', 'periodo_id', 'restaurante_id', 'producto_id', 'precio_venta_usd', 'costo_usd', 'tasa_id',
        'costo_bs', 'escaneado_por', 'entregado_en', 'escaneado_en', 'operacion', 'contingencia_id', 'origen', 'estado_aprobacion',
        'cargado_por', 'aprobado_por', 'aprobado_en',
    ];

    /**
     * Un consumo aprobado de un periodo cerrado no cambia (P3.2-04). Lo pendiente de contingencia sí puede
     * moverse al periodo en curso al aprobarse, o rechazarse, porque nunca entró en un reporte.
     */
    protected static function booted(): void
    {
        $bloquear = function (self $consumo): void {
            $periodo = Periodo::find($consumo->getOriginal('periodo_id'));

            if ($periodo?->estaCerrado() && $consumo->getOriginal('estado_aprobacion') === self::APROBADO) {
                throw new PeriodoCerrado("El periodo {$periodo->codigo} está cerrado: sus consumos no se pueden cambiar.");
            }
        };

        static::updating($bloquear);
        static::deleting($bloquear);
    }

    protected $casts = [
        'precio_venta_usd' => 'decimal:2',
        'costo_usd' => 'decimal:2',
        'costo_bs' => 'decimal:2',
        'entregado_en' => 'datetime',
        'escaneado_en' => 'datetime',
        'aprobado_en' => 'datetime',
    ];

    public function linea(): BelongsTo
    {
        return $this->belongsTo(TarjetaLinea::class, 'tarjeta_linea_id');
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class);
    }

    public function restaurante(): BelongsTo
    {
        return $this->belongsTo(Restaurante::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function tasa(): BelongsTo
    {
        return $this->belongsTo(TasaCambio::class, 'tasa_id');
    }
}
