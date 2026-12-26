<?php

namespace App\Support\Avisos;

use App\Mail\AvisoSemanalMail;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Support\Auditoria\Auditor;
use App\Support\Tableros\Tablero;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Aviso semanal informativo (V0.1 R33): cada lunes, la semana anterior por restaurante, en USD.
 * Va al gerente, al financiero y a los correos adicionales. No cierra nada.
 */
class AvisoSemanal
{
    /** @return array{semana: string, destinatarios: list<string>, enviado: bool} */
    public function enviar(?Periodo $semana = null): array
    {
        $hotel = Hotel::actual() ?? throw new \RuntimeException('No hay hotel configurado.');
        $semana ??= Periodo::actual($hotel)->anterior();
        $destinatarios = $hotel->destinatariosAvisoSemanal();
        $registro = ['semana' => $semana->codigo, 'destinatarios' => count($destinatarios)];

        if ($destinatarios === []) {
            Log::warning("Aviso semanal {$semana->codigo}: el hotel no tiene correos configurados.");
            Auditor::registrar('AVISO_SEMANAL_SIN_CORREO', $semana, despues: $registro, usuarioId: null);

            return ['semana' => $semana->codigo, 'destinatarios' => [], 'enviado' => false];
        }

        $tablero = new Tablero($semana);

        try {
            Mail::to($destinatarios)->send(new AvisoSemanalMail($hotel, $semana, $tablero->aPagar(), $tablero->totalAPagar()));
            Auditor::registrar('AVISO_SEMANAL_ENVIADO', $semana, despues: $registro, usuarioId: null);

            return ['semana' => $semana->codigo, 'destinatarios' => $destinatarios, 'enviado' => true];
        } catch (Throwable $e) {
            Log::error("Aviso semanal {$semana->codigo}: no se pudo enviar: {$e->getMessage()}");
            Auditor::registrar('AVISO_SEMANAL_FALLIDO', $semana, despues: $registro, usuarioId: null);

            return ['semana' => $semana->codigo, 'destinatarios' => $destinatarios, 'enviado' => false];
        }
    }
}
