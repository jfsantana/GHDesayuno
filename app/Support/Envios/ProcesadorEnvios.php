<?php

namespace App\Support\Envios;

use App\Mail\TarjetaDesayuno;
use App\Models\Envio;
use App\Models\Hotel;
use App\Support\Enmascarar;
use App\Support\Envios\MensajeTarjeta as Mensaje;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envía los envíos pendientes (DECISIONES §2.18). Cada canal por separado: si uno falla, el otro sale igual.
 * Nunca corre dentro de la transacción de emisión.
 */
class ProcesadorEnvios
{
    /** Un envío no se toma dos veces a la vez: mientras se procesa, su próximo intento queda reservado. */
    private const RESERVA_MINUTOS = 10;

    public function __construct(private readonly CanalWhatsapp $whatsapp) {}

    /** Procesa los pendientes a los que ya les toca. Devuelve cuántos procesó. */
    public function pendientes(int $limite = 50): int
    {
        $ids = Envio::query()
            ->where('estado', Envio::PENDIENTE)
            ->where(fn ($q) => $q->whereNull('proximo_intento_en')->orWhere('proximo_intento_en', '<=', now()))
            ->orderBy('id')
            ->limit($limite)
            ->pluck('id');

        $ids->each(fn (int $id) => $this->procesar($id));

        return $ids->count();
    }

    /** @param  iterable<int>  $ids */
    public function procesarVarios(iterable $ids): void
    {
        foreach ($ids as $id) {
            $this->procesar($id);
        }
    }

    public function procesar(int $id): void
    {
        if (! $this->reservar($id)) {
            return;
        }

        $envio = Envio::with('tarjeta.reserva')->findOrFail($id);

        if (! $envio->tarjeta->estaActiva()) {
            $this->terminar($envio, Envio::FALLIDO, 'La tarjeta ya no está activa: no se envía.');

            return;
        }

        try {
            $envio->canal === Envio::CORREO ? $this->correo($envio) : $this->whatsapp($envio);
        } catch (EnvioSinConfigurar $e) {
            // Sin proveedor o sin destino de prueba: se espera sin gastar intentos.
            $envio->update([
                'ultimo_error' => $e->getMessage(),
                'proximo_intento_en' => now()->addMinutes((int) config('desayunos.envios.espera_sin_configurar_minutos', 60)),
            ]);

            return;
        } catch (Throwable $e) {
            $this->fallo($envio, $e);

            return;
        }

        $envio->intentos++;
        $this->terminar($envio, Envio::ENVIADO);
    }

    private function correo(Envio $envio): void
    {
        $destino = $envio->destino_cifrado ?? throw new EnvioSinConfigurar('El envío no tiene destino.');

        // Fuera de production el desvío (DesvioPruebas) manda todo al buzón de prueba o al log.
        Mail::to($destino)->send(new TarjetaDesayuno($envio->tarjeta, $envio->nombre_destino, $envio->esActualizacion()));
    }

    private function whatsapp(Envio $envio): void
    {
        $destino = $envio->destino_cifrado ?? throw new EnvioSinConfigurar('El envío no tiene destino.');
        $numero = DesvioPruebas::destinoWhatsapp(app(), $destino)
            ?? throw new EnvioSinConfigurar('WhatsApp sin número de prueba (WHATSAPP_DESVIO_PRUEBAS): fuera de producción no se envía.');
        $datos = Mensaje::datos($envio->tarjeta, $envio->nombre_destino, $envio->esActualizacion());

        $this->whatsapp->enviarPlantilla($numero, (string) Hotel::actual()?->whatsapp_plantilla, [
            $datos['titular'], $datos['codigo'], $datos['vigencia'], $datos['url'],
        ]);
    }

    private function fallo(Envio $envio, Throwable $e): void
    {
        $esperas = config('desayunos.envios.esperas_minutos', [1, 5, 15, 60, 240]);
        $envio->intentos++;
        $error = self::sinDatos(class_basename($e).': '.$e->getMessage());

        Log::warning("Envío {$envio->id} ({$envio->canal}) falló en el intento {$envio->intentos}: {$error}");

        if ($envio->intentos > count($esperas)) {
            $this->terminar($envio, Envio::FALLIDO, $error);

            return;
        }

        $envio->update([
            'intentos' => $envio->intentos,
            'ultimo_error' => $error,
            'proximo_intento_en' => now()->addMinutes($esperas[$envio->intentos - 1]),
        ]);
    }

    /** ENVIADO o FALLIDO: el destino real ya no hace falta y se borra. */
    private function terminar(Envio $envio, string $estado, ?string $error = null): void
    {
        $envio->update([
            'estado' => $estado,
            'intentos' => $envio->intentos,
            'enviado_en' => $estado === Envio::ENVIADO ? now() : null,
            'ultimo_error' => $error,
            'destino_cifrado' => null,
            'nombre_destino' => null,
            'proximo_intento_en' => null,
        ]);
    }

    /** Toma el envío si está pendiente y le toca; marca el próximo intento para que nadie más lo tome. */
    private function reservar(int $id): bool
    {
        return Envio::whereKey($id)
            ->where('estado', Envio::PENDIENTE)
            ->where(fn ($q) => $q->whereNull('proximo_intento_en')->orWhere('proximo_intento_en', '<=', now()))
            ->update(['proximo_intento_en' => now()->addMinutes(self::RESERVA_MINUTOS)]) === 1;
    }

    /** El error del proveedor puede repetir el destino: correos y números quedan enmascarados. */
    public static function sinDatos(string $texto): string
    {
        $texto = preg_replace_callback('/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', fn ($m) => Enmascarar::correo($m[0]), $texto);
        $texto = preg_replace_callback('/\+?\d[\d\s-]{6,}\d/', fn ($m) => Enmascarar::telefono(preg_replace('/\s|-/', '', $m[0])), $texto);

        return mb_substr($texto, 0, 500);
    }
}
