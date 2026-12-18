<?php

namespace App\Support\Entregas;

use App\Models\CierrePago;
use App\Models\Consumo;
use App\Models\Contingencia;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Producto;
use App\Models\Tarjeta;
use App\Models\TarjetaLinea;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use App\Support\Tarjetas\ComidasDeEntrega;
use App\Support\Tarjetas\CupoHabitacion;
use App\Support\Tarjetas\NoSePuedeEmitir;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Contingencia sin sistema (SPEC §9b, DECISIONES §2.21): el administrativo del restaurante carga la
 * planilla y el administrador del hotel aprueba o rechaza cada línea.
 */
class Contingencias
{
    public const PLAZO_HORAS = 48;

    public function __construct(
        private readonly Entrega $entrega,
    ) {}

    /**
     * Valida y registra cada línea por separado.
     *
     * @param  list<array{fecha: string, hora: string, codigo: string, cantidad: int, tipo?: string}>  $lineas  tipo: la comida (Fase 4.8), desayuno si falta.
     * @return list<array{linea: int, codigo: string, aceptada: bool, motivo: ?string, mensaje: string}>
     */
    public function cargar(array $lineas, User $usuario): array
    {
        $resultados = [];

        foreach (array_values($lineas) as $i => $linea) {
            $resultados[] = ['linea' => $i + 1, 'codigo' => Str::upper(trim($linea['codigo']))] + $this->cargarUna($linea, $usuario);
        }

        return $resultados;
    }

    public function aprobar(Contingencia $contingencia, User $usuario): void
    {
        $this->decidir($contingencia, function (Contingencia $c) use ($usuario) {
            if (CierrePago::diaPagado($c->restaurante_id, $c->entregado_en->toDateString())) {
                throw new NoSePuedeEmitir('Ese día ya está pagado para el restaurante: el gerente debe revertir el cierre antes de aprobar.');
            }

            $c->update(['estado' => Contingencia::APROBADO, 'decidido_por' => $usuario->id, 'decidido_en' => now()]);
            // Lo aprobado queda en la semana de la entrega (los periodos ya no se cierran, V0.1 R32).
            $c->consumos()->update(['estado_aprobacion' => Consumo::APROBADO, 'aprobado_por' => $usuario->id, 'aprobado_en' => now()]);

            Auditor::registrar('CONTINGENCIA_APROBADA', $c, despues: ['cantidad' => $c->cantidad, 'entregado_en' => $c->entregado_en->format('Y-m-d H:i')], usuarioId: $usuario->id);
        });
    }

    public function rechazar(Contingencia $contingencia, User $usuario): void
    {
        $this->decidir($contingencia, function (Contingencia $c) use ($usuario) {
            $c->update(['estado' => Contingencia::RECHAZADO, 'decidido_por' => $usuario->id, 'decidido_en' => now()]);
            $c->consumos()->update(['estado_aprobacion' => Consumo::RECHAZADO, 'aprobado_por' => $usuario->id, 'aprobado_en' => now()]);
            // Esos desayunos vuelven a quedar disponibles ese día.
            foreach ($c->consumos()->get()->countBy('tarjeta_linea_id') as $lineaId => $n) {
                TarjetaLinea::whereKey($lineaId)->decrement('consumidos', $n);
            }

            Auditor::registrar('CONTINGENCIA_RECHAZADA', $c, despues: ['cantidad' => $c->cantidad, 'entregado_en' => $c->entregado_en->format('Y-m-d H:i')], usuarioId: $usuario->id);
        });
    }

    /** @return array{aceptada: bool, motivo: ?string, mensaje: string} */
    private function cargarUna(array $linea, User $usuario): array
    {
        $momento = CarbonImmutable::parse($linea['fecha'].' '.$linea['hora'], config('app.timezone'));
        $cantidad = (int) $linea['cantidad'];
        $codigo = $linea['codigo'];
        $tipo = in_array($linea['tipo'] ?? null, Producto::tipos(), true) ? $linea['tipo'] : Producto::DESAYUNO;

        if ($momento->isFuture() || $momento->lt(now()->subHours(self::PLAZO_HORAS))) {
            return $this->registrarRechazo(EscaneoRechazado::FUERA_DE_PLAZO, $momento->isFuture() ? 'La fecha y hora son futuras.' : 'Pasaron más de 48 horas desde la entrega.', $codigo, null, $momento, $cantidad, $usuario);
        }

        // Un día pagado no admite contingencias de ese restaurante (V0.1 R36, Fase 4.6).
        if ($usuario->restaurante_id && CierrePago::diaPagado($usuario->restaurante_id, $momento->toDateString())) {
            return $this->registrarRechazo(EscaneoRechazado::DIA_PAGADO, 'Ese día ya está pagado: no admite contingencias.', $codigo, null, $momento, $cantidad, $usuario);
        }

        $tarjeta = preg_match('/^['.Tarjeta::ALFABETO_CODIGO.']{6}$/', Str::upper(preg_replace('/[\s-]+/', '', $codigo))) ? $this->entrega->buscar($codigo) : null;

        if (! $tarjeta) {
            return $this->registrarRechazo(EscaneoRechazado::INEXISTENTE, 'No existe ninguna tarjeta con ese código.', $codigo, null, $momento, $cantidad, $usuario);
        }

        if ($rechazo = $this->rechazo($tarjeta, $momento, $cantidad, $tipo)) {
            return $this->registrarRechazo($rechazo[0], $rechazo[1], $codigo, $tarjeta, $momento, $cantidad, $usuario);
        }

        return DB::transaction(function () use ($tarjeta, $momento, $cantidad, $codigo, $usuario, $tipo) {
            // Bloqueo de la tarjeta: lo del día se cuenta otra vez con la fila bloqueada.
            $tarjeta = Tarjeta::with('lineas.producto')->whereKey($tarjeta->id)->lockForUpdate()->firstOrFail();

            if ($rechazo = $this->rechazo($tarjeta, $momento, $cantidad, $tipo)) {
                return $this->registrarRechazo($rechazo[0], $rechazo[1], $codigo, $tarjeta, $momento, $cantidad, $usuario);
            }

            // La comida de cada desayuno sale de su artículo del ICG, como en la caja (Fase 4.7).
            $lineas = ComidasDeEntrega::lineas($tarjeta, $momento->startOfDay(), $cantidad, $tipo);
            $restaurante = $usuario->restaurante;
            $periodo = Periodo::deLaFecha(Hotel::actual(), $momento);
            $contingencia = Contingencia::create([
                'tarjeta_id' => $tarjeta->id, 'restaurante_id' => $restaurante->id, 'entregado_en' => $momento,
                'cantidad' => $cantidad, 'tipo' => $tipo, 'estado' => Contingencia::PENDIENTE, 'cargado_por' => $usuario->id,
            ]);

            foreach ($lineas as $linea) {
                Consumo::create([
                    'tarjeta_linea_id' => $linea->id, 'periodo_id' => $periodo->id, 'restaurante_id' => $restaurante->id,
                    'producto_id' => $linea->producto_id, 'precio_venta_usd' => $linea->precio_venta_usd, 'costo_usd' => $restaurante->costoDe($linea->producto),
                    'escaneado_por' => null,
                    'entregado_en' => $momento, 'escaneado_en' => now(), 'operacion' => (string) Str::uuid(), 'contingencia_id' => $contingencia->id,
                    'origen' => Consumo::CONTINGENCIA, 'estado_aprobacion' => Consumo::PENDIENTE, 'cargado_por' => $usuario->id,
                ]);
                $linea->increment('consumidos');
            }

            Auditor::registrar('CONTINGENCIA_CARGADA', $contingencia, despues: ['codigo' => $tarjeta->codigo, 'tipo' => $tipo, 'cantidad' => $cantidad, 'entregado_en' => $momento->format('Y-m-d H:i')], usuarioId: $usuario->id);

            return ['aceptada' => true, 'motivo' => null, 'mensaje' => 'Aceptada: '.Producto::nombreTipo($tipo, $cantidad).', pendiente(s) de aprobación.'];
        });
    }

    /** @return array{0: string, 1: string}|null En el orden de PROPUESTA-FASE-2.5. */
    private function rechazo(Tarjeta $tarjeta, CarbonImmutable $momento, int $cantidad, string $tipo = Producto::DESAYUNO): ?array
    {
        $hotel = Hotel::actual();
        $dia = $momento->startOfDay();

        if ($tarjeta->estado === Tarjeta::ANULADA && ($tarjeta->anulada_en === null || $tarjeta->anulada_en->lte($momento))) {
            return [EscaneoRechazado::ANULADO, 'En esa fecha y hora la tarjeta ya estaba anulada.'];
        }

        if ($tarjeta->anulacion_solicitada_en?->lte($momento) && in_array($tarjeta->estado, [Tarjeta::ANULACION_SOLICITADA, Tarjeta::ANULADA], true)) {
            return [EscaneoRechazado::EN_ANULACION, 'En esa fecha y hora la tarjeta tenía la anulación solicitada.'];
        }

        if ($hotel && ! $hotel->abierto($tipo, $momento)) {
            $horario = $hotel->textoHorario($tipo);

            return [EscaneoRechazado::FUERA_DE_HORARIO, 'La hora está fuera del horario '.Producto::delTipo($tipo).($horario ? " ({$horario})" : ': el hotel no tiene ese horario').'.'];
        }

        if ($dia->lt($tarjeta->valido_desde) || $dia->gt($tarjeta->valido_hasta)) {
            return [EscaneoRechazado::VENCIDO, 'La fecha está fuera de la vigencia de la tarjeta.'];
        }

        // Cupo de ese día con las comidas de ese tipo de la habitación (V0.1 R11, Fase 4.3; Fase 4.8).
        $cupo = CupoHabitacion::de($tarjeta, $tipo);
        $tocaban = ! $tarjeta->esManual() && $tarjeta->linea === null ? 0 : $cupo->tocaban($dia);

        if ($tocaban === 0) {
            return [EscaneoRechazado::SIN_DERECHO_HOY, 'Ese día no le tocaba '.Producto::singular($tipo).'.'];
        }

        $quedaban = $cupo->quedan($dia);

        if ($cantidad > $quedaban) {
            return [EscaneoRechazado::AGOTADO, "Ese día solo le quedaba(n) {$quedaban} de {$tocaban}."];
        }

        return null;
    }

    private function registrarRechazo(string $motivo, string $mensaje, string $codigo, ?Tarjeta $tarjeta, CarbonImmutable $momento, int $cantidad, User $usuario): array
    {
        EscaneoRechazado::create([
            'codigo_leido' => mb_substr(trim($codigo), 0, 100), 'motivo' => $motivo, 'origen' => EscaneoRechazado::CONTINGENCIA,
            'entregado_en' => $momento, 'cantidad' => $cantidad, 'tarjeta_id' => $tarjeta?->id,
            'restaurante_id' => $usuario->restaurante_id, 'usuario_id' => $usuario->id, 'momento' => now(),
        ]);

        return ['aceptada' => false, 'motivo' => $motivo, 'mensaje' => $mensaje];
    }

    /** Aprueba o rechaza con la fila bloqueada: una línea se decide una sola vez. */
    private function decidir(Contingencia $contingencia, callable $cambio): void
    {
        DB::transaction(function () use ($contingencia, $cambio) {
            $fila = Contingencia::whereKey($contingencia->id)->lockForUpdate()->firstOrFail();

            if ($fila->estado !== Contingencia::PENDIENTE) {
                throw new NoSePuedeEmitir('Esa entrega de contingencia ya fue decidida.');
            }

            $cambio($fila);
        });
    }
}
