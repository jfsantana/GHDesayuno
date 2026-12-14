<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Tarjeta extends Model
{
    /** Sin caracteres que se confunden al leerlos o dictarlos: 0, O, 1, I, L. */
    public const ALFABETO = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const LARGO_CODIGO = 6;

    /** Cómo se llama cada estado en pantalla. El valor guardado no cambia. */
    public const ETIQUETAS_ESTADO = [
        'virgen' => 'Nueva sin uso',
        'activa' => 'Activa',
        'completada' => 'Completada',
        'anulada' => 'Anulada',
    ];

    protected $primaryKey = 'codigo';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $attributes = [
        'estado' => 'virgen',
    ];

    protected $fillable = [
        'codigo',
        'evento_id',
        'estado',
        'nombre_cliente',
        'activado_por',
        'activado_en',
    ];

    protected $casts = [
        'evento_id' => 'integer',
        'activado_por' => 'integer',
        'activado_en' => 'datetime',
    ];

    /** Acepta lo que escriba una persona: minúsculas, espacios o guiones. */
    public static function normalizarCodigo(string $codigo): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', $codigo));
    }

    public static function esCodigoValido(string $codigo): bool
    {
        return preg_match('/^['.self::ALFABETO.']{'.self::LARGO_CODIGO.'}\z/', $codigo) === 1;
    }

    /**
     * Código a partir de lo que lee la cámara (`https://dominio/t/CODIGO`) o de lo que
     * se escribe a mano (`CODIGO`). Devuelve null si no es un código de tarjeta.
     */
    public static function extraerCodigo(string $texto): ?string
    {
        $texto = trim($texto);

        if (preg_match('#/t/([^/?\#\s]+)/?(?:[?\#].*)?\z#i', $texto, $partes)) {
            $texto = $partes[1];
        }

        $codigo = self::normalizarCodigo($texto);

        return self::esCodigoValido($codigo) ? $codigo : null;
    }

    public function etiquetaEstado(): string
    {
        return self::ETIQUETAS_ESTADO[$this->estado];
    }

    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    /**
     * Usuario de caja que activó la tarjeta. No se llama `activadoPor` para que
     * al serializar no sobrescriba la columna `activado_por`.
     */
    public function activador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activado_por');
    }

    public function ventaItems(): HasMany
    {
        return $this->hasMany(VentaItem::class, 'tarjeta_codigo', 'codigo');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'tarjeta_codigo', 'codigo');
    }

    public function entregas(): HasManyThrough
    {
        return $this->hasManyThrough(EntregaLog::class, VentaItem::class, 'tarjeta_codigo', 'venta_item_id', 'codigo', 'id');
    }
}
