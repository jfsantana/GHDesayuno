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

    public $timestamps = false;

    protected $table = 'escaneos_rechazados';

    protected $fillable = ['codigo_leido', 'motivo', 'tarjeta_id', 'restaurante_id', 'usuario_id', 'momento'];

    protected $casts = ['momento' => 'datetime'];

    public function tarjeta(): BelongsTo
    {
        return $this->belongsTo(Tarjeta::class);
    }

    public function restaurante(): BelongsTo
    {
        return $this->belongsTo(Restaurante::class);
    }
}
