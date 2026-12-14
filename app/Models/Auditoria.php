<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Registro de auditoría: solo inserciones. El modelo impide modificar o borrar filas,
 * y en producción la cuenta de la base no tiene UPDATE ni DELETE sobre la tabla.
 */
class Auditoria extends Model
{
    public $timestamps = false;

    protected $table = 'auditoria';

    protected $fillable = ['momento', 'usuario_id', 'accion', 'entidad', 'entidad_id', 'antes', 'despues', 'ip'];

    protected $casts = [
        'momento' => 'datetime',
        'antes' => 'array',
        'despues' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La auditoría no se puede modificar.'));
        static::deleting(fn () => throw new LogicException('La auditoría no se puede borrar.'));
    }

    /** También bloquea las actualizaciones y borrados masivos (Auditoria::where(...)->update()). */
    public function newEloquentBuilder($query): Builder
    {
        return new class($query) extends Builder
        {
            public function update(array $values)
            {
                throw new LogicException('La auditoría no se puede modificar.');
            }

            public function delete()
            {
                throw new LogicException('La auditoría no se puede borrar.');
            }

            public function forceDelete()
            {
                throw new LogicException('La auditoría no se puede borrar.');
            }
        };
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
