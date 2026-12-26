<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EscaneoRechazado extends Model
{
    public const AGOTADO = 'AGOTADO';

    public const VENCIDO = 'VENCIDO';

    public const EN_ANULACION = 'EN_ANULACION';

    public const ANULADO = 'ANULADO';

    public const INEXISTENTE = 'INEXISTENTE';

    public const FUERA_DE_HORARIO = 'FUERA_DE_HORARIO';

    public const SIN_DERECHO_HOY = 'SIN_DERECHO_HOY';

    public const FUERA_DE_PLAZO = 'FUERA_DE_PLAZO';

    /** El día ya está pagado para ese restaurante (V0.1 R36, Fase 4.6). */
    public const DIA_PAGADO = 'DIA_PAGADO';

    public const ESCANEO = 'ESCANEO';

    public const CONTINGENCIA = 'CONTINGENCIA';

    public $timestamps = false;

    protected $table = 'escaneos_rechazados';

    protected $fillable = ['codigo_leido', 'motivo', 'origen', 'entregado_en', 'cantidad', 'tarjeta_id', 'restaurante_id', 'usuario_id', 'momento'];

    protected $casts = ['momento' => 'datetime', 'entregado_en' => 'datetime'];

    public function tarjeta(): BelongsTo
    {
        return $this->belongsTo(Tarjeta::class);
    }

    public function restaurante(): BelongsTo
    {
        return $this->belongsTo(Restaurante::class);
    }
}
