<?php

use App\Models\Hotel;
use App\Models\Periodo;
use App\Support\Avisos\AvisoSemanal;
use App\Support\Conexiones;
use App\Support\Derechos\Sincronizador;
use App\Support\Enmascarar;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Tarjetas\Conciliacion;
use App\Support\Tarjetas\TicketsHabitacion;
use App\Support\Tarjetas\TicketsManuales;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| P0-04: comprueba la conexión `icg` contra la base puente. Se corre a mano
| (`php artisan icg:probar`), nunca desde `php artisan test`: las pruebas usan IcgFalso.
*/
Artisan::command('icg:probar', function () {
    try {
        $fila = DB::connection('icg')->selectOne('SELECT 1 AS ok, DB_NAME() AS base, SUSER_SNAME() AS cuenta');
    } catch (Throwable $e) {
        $this->error('El ICG no responde: '.$e->getMessage());

        return 1;
    }

    $this->info("ICG responde. Base: {$fila->base}. Cuenta: {$fila->cuenta}.");

    $diagnostico = Conexiones::diagnosticoIcg();

    if (! $diagnostico['ok']) {
        $this->error($diagnostico['mensaje']);

        return 1;
    }

    $this->info($diagnostico['mensaje']);

    return 0;
})->purpose('Comprueba la conexión con el ICG (base puente) y sus procedimientos');

/*
| Consulta manual de una reserva por la puerta controlada (pruebas P1.4-01 y P1.4-02).
| El contacto sale enmascarado: no se muestra completo ni queda en la terminal.
*/
Artisan::command('icg:reserva {numero}', function (IcgGateway $icg, string $numero) {
    try {
        $reserva = $icg->buscarReserva($numero);
        $contacto = $icg->contacto($numero);
    } catch (IcgNoDisponible $e) {
        $this->error($e->getMessage());

        return 1;
    }

    if (! $reserva) {
        $this->warn("La reserva {$numero} no existe en el ICG.");

        return 1;
    }

    $this->table(['Campo', 'Valor'], [
        ['Reserva', $reserva->numero],
        ['Check-in', $reserva->checkIn->format('d/m/Y')],
        ['Check-out', $reserva->checkOut->format('d/m/Y')],
        ['Estado de la reserva', "{$reserva->estado} · {$reserva->nombreEstado()}"],
        ['Habitaciones', collect($reserva->lineas)->map(fn ($l) => "#{$l->linea}: {$l->nombreEstado()}, hab. ".($l->habitacion ?: '—').", {$l->regimen}, {$l->personas()} pax")->implode(' | ') ?: '—'],
        ['Desayuno hoy', $reserva->motivoSinServicio() ?? "Sí · {$reserva->personasConDerecho()} pax · habitación(es) ".implode(', ', $reserva->habitaciones())],
        ['Titular', $reserva->titular ? Str::mask($reserva->titular, '*', 3) : '—'],
        ['Teléfono', (Enmascarar::telefono($contacto?->telefono()) ?? 'Falta: lo escribe recepción').' ('.($contacto?->origen('telefono') ?? '—').')'],
        ['Correo', (Enmascarar::correo($contacto?->correo()) ?? 'Falta: lo escribe recepción').' ('.($contacto?->origen('correo') ?? '—').')'],
    ]);

    return 0;
})->purpose('Consulta una reserva del ICG por la puerta controlada (contacto enmascarado)');

/*
| Fase 2.2 (DECISIONES §2.18): reintenta los envíos pendientes a los que ya les toca.
| Lo corre schedule:run cada minuto (tarea programada de Windows).
*/
Artisan::command('envios:procesar', function (ProcesadorEnvios $procesador) {
    $this->info('Envíos procesados: '.$procesador->pendientes());
})->purpose('Envía o reintenta los correos y WhatsApp pendientes');

// Solo en production: en desarrollo se trabaja con una copia de producción y los reintentos se lanzan a mano.
Schedule::command('envios:procesar')->everyMinute()->withoutOverlapping(5)->environments(['production', 'qas']);

/*
| V0.1 R10 (Fase 4.3): cada 15 minutos vence los tickets de las habitaciones con check-out, pasado el cierre del
| desayuno del día de salida. La creación, el reenvío y la anulación los hace la relectura del ICG (icg:sincronizar
| e icg:cola). Solo en production, como los envíos (en local se corre a mano).
*/
Artisan::command('tarjetas:vencer', function (TicketsHabitacion $tickets, TicketsManuales $manuales, Conciliacion $conciliacion) {
    // Fase 4.4: también vence los manuales y concilia sola la contingencia que quedó por conciliar de un día anterior.
    $conciliadas = $conciliacion->conciliarPendientes();
    $this->info('Tickets vencidos: '.($tickets->vencer() + $manuales->vencer()).". Contingencias conciliadas: {$conciliadas}.");
})->purpose('Vence los tickets terminados y concilia las contingencias pendientes');

Schedule::command('tarjetas:vencer')->everyFifteenMinutes()->withoutOverlapping(10)->environments(['production', 'qas']);

/*
| Fase 4.1 (V0.1 R33): aviso semanal informativo, los lunes a las 07:00, con la semana anterior.
| Solo en production; en local se corre a mano (con el desvío de correo activo).
*/
/*
 * Desayunos por habitación (V0.1 Fase 4.2). Sin número: una vuelta de la revisión periódica
 * (reservas modificadas en el ICG desde la vuelta anterior y las pendientes). Con número: relee esa reserva.
 */
Artisan::command('icg:sincronizar {reserva? : Número de reserva del ICG}', function (Sincronizador $sincronizador, ?string $reserva = null) {
    try {
        if ($reserva !== null) {
            $ref = $sincronizador->releer($reserva);
            $this->info($ref ? "Reserva {$reserva} releída: ".$ref->habitacionesIcg()->count().' habitación(es).' : "La reserva {$reserva} no existe en el ICG.");

            return 0;
        }

        $r = $sincronizador->vuelta();
        $this->info("Reservas releídas: {$r['leidas']}. Sin poder leer: {$r['fallidas']}.");

        return $r['fallidas'] > 0 ? 1 : 0;
    } catch (LockTimeoutException) {
        $this->error('La reserva se está releyendo en este momento; prueba de nuevo en unos segundos.');

        return 1;
    } catch (IcgNoDisponible $e) {
        $this->error($e->getMessage());

        return 1;
    }
})->purpose('Relee del ICG los desayunos por habitación');

Schedule::command('icg:sincronizar')->everyTwoMinutes()->withoutOverlapping(10)->environments(['production', 'qas']);

/* Aviso inmediato (V0.1 S2): relee las reservas que anotó el disparador del ICG (database/icg/04_cola.sql). */
Artisan::command('icg:cola', function (Sincronizador $sincronizador) {
    try {
        $r = $sincronizador->cola();

        if ($r['leidas'] + $r['fallidas'] > 0) {
            $this->info("Reservas releídas: {$r['leidas']}. Sin poder leer: {$r['fallidas']}.");
        }

        return 0;
    } catch (IcgNoDisponible $e) {
        $this->error($e->getMessage());

        return 1;
    }
})->purpose('Relee las reservas avisadas por el ICG');

Schedule::command('icg:cola')->everyTenSeconds()->withoutOverlapping(2)->environments(['production', 'qas']);

Artisan::command('avisos:semanal {semana? : Código AAAA-Snn; por defecto la semana anterior}', function (AvisoSemanal $aviso, ?string $semana = null) {
    $periodo = null;

    if ($semana) {
        $periodo = Periodo::semanas()->where('hotel_id', Hotel::actual()?->id)->where('codigo', strtoupper($semana))->first();

        if (! $periodo) {
            $this->error("No existe la semana {$semana}.");

            return 1;
        }
    }

    $r = $aviso->enviar($periodo);
    $this->info($r['enviado'] ? "Aviso de la semana {$r['semana']} enviado a ".count($r['destinatarios']).' correo(s).' : "Aviso de la semana {$r['semana']} sin enviar: revisa los correos del hotel y el log.");

    return $r['enviado'] ? 0 : 1;
})->purpose('Envía el aviso semanal de desayunos (semana anterior)');

Schedule::command('avisos:semanal')->weeklyOn(1, '07:00')->withoutOverlapping(30)->environments(['production', 'qas']);

/*
| Correo de prueba del asistente de instalación (Fase 4.10, paso 7). Fuera de production
| llega al buzón de desvío (DesvioPruebas) o queda en el log.
*/
Artisan::command('instalacion:correo-prueba {destino}', function (string $destino) {
    if (! filter_var($destino, FILTER_VALIDATE_EMAIL)) {
        $this->error('La dirección no es válida.');

        return 1;
    }

    try {
        Mail::raw('Correo de prueba de la instalación de '.config('app.name').' ('.app()->environment().').', function ($mensaje) use ($destino) {
            $mensaje->to($destino)->subject('Prueba de instalación · '.config('app.name'));
        });
    } catch (Throwable $e) {
        $this->error('No se pudo enviar: '.$e->getMessage());

        return 1;
    }

    $desvio = app()->environment('production') ? null : (config('desayunos.desvio.correo') ?: 'el log (sin buzón de desvío)');
    $this->info($desvio ? "Enviado. Fuera de producción llega a {$desvio}." : "Enviado a {$destino}.");

    return 0;
})->purpose('Envía un correo de prueba (asistente de instalación)');
