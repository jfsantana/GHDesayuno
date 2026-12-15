<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class CorteReporte extends Model
{
    public const RESTAURANTE_CONSOLIDADO = 'RESTAURANTE_CONSOLIDADO';

    public const RESTAURANTE_DETALLE = 'RESTAURANTE_DETALLE';

    public const HOTEL_CONCILIACION = 'HOTEL_CONCILIACION';

    public const HOTEL_CANTIDADES = 'HOTEL_CANTIDADES';

    public const HOTEL_DINERO = 'HOTEL_DINERO';

    public const TIPOS_RESTAURANTE = [self::RESTAURANTE_CONSOLIDADO, self::RESTAURANTE_DETALLE];

    public const TIPOS_HOTEL = [self::HOTEL_CONCILIACION, self::HOTEL_CANTIDADES, self::HOTEL_DINERO];

    protected $table = 'cortes_reporte';

    protected $fillable = [
        'periodo_id', 'restaurante_id', 'tipo', 'desayunos', 'total_usd', 'total_bs', 'archivo', 'huella', 'generado_por', 'generado_en',
    ];

    protected $casts = [
        'total_usd' => 'decimal:2',
        'total_bs' => 'decimal:2',
        'generado_en' => 'datetime',
    ];

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class);
    }

    public function restaurante(): BelongsTo
    {
        return $this->belongsTo(Restaurante::class);
    }

    /** El PDF guardado sigue igual al generado (P3.2-05). */
    public function integro(): bool
    {
        $disco = Storage::disk('local');

        return $this->archivo !== null && $disco->exists($this->archivo)
            && hash_equals($this->huella, hash('sha256', $disco->get($this->archivo)));
    }
}
