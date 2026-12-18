<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tarjeta extends Model
{
    public const ACTIVA = 'ACTIVA';

    public const CONSUMIDA = 'CONSUMIDA';

    public const VENCIDA = 'VENCIDA';

    public const ANULACION_SOLICITADA = 'ANULACION_SOLICITADA';

    public const ANULADA = 'ANULADA';

    /** Ticket de contingencia cerrado al conciliarlo con el ticket de su habitación (V0.1 R29). */
    public const CONCILIADA = 'CONCILIADA';

    /** Estados que cuentan como "activa" para la regla de una tarjeta por reserva. */
    public const ESTADOS_ACTIVOS = [self::ACTIVA, self::ANULACION_SOLICITADA];

    public const ESTADOS_FINALES = [self::CONSUMIDA, self::VENCIDA, self::ANULADA, self::CONCILIADA];

    public const RECEPCION = 'RECEPCION';

    public const API_ICG = 'API_ICG';

    /** Ticket por habitación creado por el sistema desde el ICG (V0.1 R8). */
    public const ICG = 'ICG';

    /** Ticket manual creado por recepción o el gerente (V0.1 R24). */
    public const MANUAL = 'MANUAL';

    // Tipos de ticket (V0.1 R24, R28): el de habitación lo crea el sistema; los demás son manuales.
    public const HABITACION = 'HABITACION';

    public const CORTESIA = 'CORTESIA';

    public const CONTINGENCIA = 'CONTINGENCIA';

    public const INTERNO = 'INTERNO';

    public const TIPOS = [
        self::HABITACION => 'Habitación', self::CORTESIA => 'Cortesía',
        self::CONTINGENCIA => 'Contingencia', self::INTERNO => 'Personal interno',
    ];

    public const TIPOS_MANUALES = [self::CORTESIA, self::CONTINGENCIA, self::INTERNO];

    public const POR_DIA = 'POR_DIA';

    public const TOTAL = 'TOTAL';

    /** Alfabeto del código legible: sin 0, O, 1, I ni L. */
    public const ALFABETO_CODIGO = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    protected $fillable = [
        'codigo', 'token_qr', 'tipo', 'beneficiario_id', 'modo_cantidad', 'cantidad', 'observacion', 'num_reserva_declarada',
        'conciliada_con_id', 'por_conciliar_en', 'conciliada_en', 'conciliada_por', 'reserva_ref_id', 'linea', 'habitacion', 'huella_derechos', 'valido_desde', 'valido_hasta', 'total_usd', 'estado', 'origen',
        'emitida_por', 'emitida_en', 'motivo_anulacion', 'anulacion_solicitada_por', 'anulacion_solicitada_en',
        'anulada_por', 'anulada_en', 'vencida_en', 'desayunos_no_consumidos',
    ];

    protected $hidden = ['token_qr'];

    protected $casts = [
        'vencida_en' => 'datetime',
        'desayunos_no_consumidos' => 'integer',
        'linea' => 'integer',
        'cantidad' => 'integer',
        'por_conciliar_en' => 'datetime',
        'conciliada_en' => 'datetime',
        'habitacion' => 'integer',
        'valido_desde' => 'date',
        'valido_hasta' => 'date',
        'total_usd' => 'decimal:2',
        'emitida_en' => 'datetime',
        'anulacion_solicitada_en' => 'datetime',
        'anulada_en' => 'datetime',
    ];

    /** Código legible de 6 caracteres, sin 0 O 1 I L. */
    public static function nuevoCodigo(): string
    {
        $codigo = '';

        for ($i = 0; $i < 6; $i++) {
            $codigo .= self::ALFABETO_CODIGO[random_int(0, strlen(self::ALFABETO_CODIGO) - 1)];
        }

        return $codigo;
    }

    /** Token del QR: aleatorio, sin datos de la reserva ni del huésped. */
    public static function nuevoToken(): string
    {
        return bin2hex(random_bytes(24));
    }

    /** Dirección que lleva el QR: la página de consulta del huésped. */
    public function urlConsulta(): string
    {
        return route('tarjeta.consulta', $this->token_qr);
    }

    /** Habitación de la reserva con sus desayunos calculados (V0.1 Fase 4.2); null en las tarjetas de V0. */
    public function habitacionIcg(): ?ReservaHabitacion
    {
        if ($this->linea === null) {
            return null;
        }

        return ReservaHabitacion::with('derechos')->where('reserva_ref_id', $this->reserva_ref_id)->where('linea', $this->linea)->first();
    }

    public function esManual(): bool
    {
        return $this->tipo !== null && $this->tipo !== self::HABITACION;
    }

    public function nombreTipo(): string
    {
        return self::TIPOS[$this->tipo ?? self::HABITACION] ?? $this->tipo;
    }

    /** Quién usa el ticket, para la caja: el beneficiario del manual o el titular de la reserva. */
    public function titular(): ?string
    {
        return $this->esManual() ? $this->beneficiario?->nombre : $this->reserva?->nombre_titular;
    }

    /** Contingencia avisada como "por conciliar": el ICG trajo el ticket de su habitación. */
    public function porConciliar(): bool
    {
        return $this->tipo === self::CONTINGENCIA && $this->por_conciliar_en !== null && $this->estaActiva();
    }

    public function estaActiva(): bool
    {
        return in_array($this->estado, self::ESTADOS_ACTIVOS, true);
    }

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(ReservaRef::class, 'reserva_ref_id');
    }

    public function beneficiario(): BelongsTo
    {
        return $this->belongsTo(Beneficiario::class);
    }

    /** Contingencia: el ticket de la habitación con el que se concilia. */
    public function conciliadaCon(): BelongsTo
    {
        return $this->belongsTo(self::class, 'conciliada_con_id');
    }

    /** Ticket de habitación: las contingencias conciliadas (o por conciliar) con él. */
    public function contingencias(): HasMany
    {
        return $this->hasMany(self::class, 'conciliada_con_id');
    }

    public function lineas(): HasMany
    {
        return $this->hasMany(TarjetaLinea::class);
    }

    public function envios(): HasMany
    {
        return $this->hasMany(Envio::class);
    }

    public function emisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emitida_por');
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulacion_solicitada_por');
    }

    public function anulador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulada_por');
    }

    /** Nombre del estado en pantalla (CLAUDE.md, estados de la tarjeta). */
    public function nombreEstado(): string
    {
        return [
            self::ACTIVA => 'Activa', self::CONSUMIDA => 'Consumida', self::VENCIDA => 'Vencida',
            self::ANULACION_SOLICITADA => 'Anulación solicitada', self::ANULADA => 'Anulada', self::CONCILIADA => 'Conciliada',
        ][$this->estado] ?? $this->estado;
    }
}
