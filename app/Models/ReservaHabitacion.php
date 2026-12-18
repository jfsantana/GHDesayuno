<?php

namespace App\Models;

use App\Support\Icg\LineaReservaIcg;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Habitación de una reserva tal como se leyó del ICG para calcular sus desayunos (V0.1 Fase 4.2). */
class ReservaHabitacion extends Model
{
    protected $table = 'reserva_habitaciones';

    protected $fillable = ['reserva_ref_id', 'linea', 'habitacion', 'estado', 'entrada', 'salida'];

    protected $casts = [
        'linea' => 'integer',
        'habitacion' => 'integer',
        'estado' => 'integer',
        'entrada' => 'date',
        'salida' => 'date',
    ];

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(ReservaRef::class, 'reserva_ref_id');
    }

    public function derechos(): HasMany
    {
        return $this->hasMany(Derecho::class);
    }

    /**
     * Desayunos de cada día de la estadía, de la entrada a la salida: los del régimen de ese día y los adicionales
     * vigentes (sin descontar lo ya entregado: eso llega con la entrega por habitación, Fase 4.5).
     *
     * @return list<array{dia: CarbonImmutable, regimen: int, adicionales: int, total: int}>
     */
    public function dias(): array
    {
        $dias = [];
        $dia = CarbonImmutable::parse($this->entrada)->startOfDay();
        $fin = CarbonImmutable::parse($this->salida)->startOfDay();

        for (; $dia->lte($fin); $dia = $dia->addDay()) {
            $vigentes = $this->derechos->filter(fn (Derecho $d) => $d->desde && $d->desde->lte($dia) && $d->hasta->gte($dia));
            $regimen = (int) $vigentes->where('origen', Derecho::REGIMEN)->sum('cantidad');
            $adicionales = (int) $vigentes->where('origen', Derecho::ADICIONAL)->sum('cantidad');
            // Fase 4.8: también por tipo de comida, para mostrar "2 D · 2 C" al huésped.
            $tipos = [];

            foreach (Producto::tipos() as $tipo) {
                $delTipo = $vigentes->where('tipo', $tipo);
                $n = (int) $delTipo->sum('cantidad');

                if ($n > 0) {
                    $tipos[$tipo] = ['regimen' => (int) $delTipo->where('origen', Derecho::REGIMEN)->sum('cantidad'), 'adicionales' => (int) $delTipo->where('origen', Derecho::ADICIONAL)->sum('cantidad')];
                }
            }

            $dias[] = ['dia' => $dia, 'regimen' => $regimen, 'adicionales' => $adicionales, 'total' => $regimen + $adicionales, 'tipos' => $tipos];
        }

        return $dias;
    }

    public function nombreEstado(): string
    {
        return LineaReservaIcg::ESTADOS[$this->estado] ?? 'Estado '.$this->estado;
    }
}
