<?php

use App\Support\Enmascarar;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Reportes\CierrePeriodos;
use App\Support\Tarjetas\RevisionIcg;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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

    return 0;
})->purpose('Comprueba la conexión con el ICG (base puente)');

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
Schedule::command('envios:procesar')->everyMinute()->withoutOverlapping(5)->environments(['production']);

/*
| Fase 2.3 (CLAUDE.md regla 7c): cada 15 minutos revisa en el ICG las reservas de las tarjetas activas:
| anula, vence, reenvía o avisa. Solo en production, como los envíos (en local se corre a mano).
*/
Artisan::command('tarjetas:revisar-icg', function (RevisionIcg $revision) {
    $r = $revision->correr();
    $this->info("Revisadas: {$r['revisadas']} · anuladas: {$r['anuladas']} · vencidas: {$r['vencidas']} · reenviadas: {$r['reenviadas']} · avisos: {$r['avisos']}");
})->purpose('Revisa en el ICG las reservas de las tarjetas activas');

Schedule::command('tarjetas:revisar-icg')->everyFifteenMinutes()->withoutOverlapping(10)->environments(['production']);

/*
| Fase 3.2 (CLAUDE.md regla 2): cierra los periodos de meses ya terminados (a las 00:00 del día 1 y los
| atrasados si el servidor estuvo apagado), genera los reportes y los envía al gerente.
| Cada hora en production; en local se corre a mano.
*/
Artisan::command('periodos:cerrar', function (CierrePeriodos $cierre) {
    // Los PDF de un mes grande piden más memoria que la de una petición web.
    ini_set('memory_limit', '1024M');
    $cerrados = $cierre->correr();
    $this->info($cerrados === [] ? 'No hay periodos por cerrar.' : 'Periodos cerrados: '.implode(', ', $cerrados));
})->purpose('Cierra los periodos de meses terminados y genera sus reportes');

Schedule::command('periodos:cerrar')->hourly()->withoutOverlapping(60)->environments(['production']);
