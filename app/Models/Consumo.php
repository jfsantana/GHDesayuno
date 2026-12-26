<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una unidad entregada. El cobro del restaurante usa costo_usd (solo USD, V0.1 R30; tasa_id y costo_bs son historia de V0). */
class Consumo extends Model
{
    public const ESCANEO = 'ESCANEO';

    public const CONTINGENCIA = 'CONTINGENCIA';

    public const APROBADO = 'APROBADO';

    public const PENDIENTE = 'PENDIENTE';

    public const RECHAZADO = 'RECHAZADO';

    /** Anulado por el restaurante: lo registró por error (Fase 4.8). No se paga y vuelve al ticket. */
    public const ANULADO = 'ANULADO';

    /** Los que no cuentan como entregados ni se pagan. */
    public const NO_CUENTAN = [self::RECHAZADO, self::ANULADO];

    protected $fillable = [
        'tarjeta_linea_id', 'periodo_id', 'restaurante_id', 'producto_id', 'precio_venta_usd', 'costo_usd', 'tasa_id',
        'costo_bs', 'escaneado_por', 'entregado_en', 'escaneado_en', 'operacion', 'contingencia_id', 'origen', 'estado_aprobacion',
        'cargado_por', 'aprobado_por', 'aprobado_en', 'cierre_pago_id',
    ];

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
