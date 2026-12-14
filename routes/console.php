<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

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
