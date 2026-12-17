<?php

namespace App\Support;

use App\Models\Hotel;
use App\Models\Periodo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Identidad visual del hotel (nombre, logo y colores) que usan los layouts.
 */
final class Marca
{
    private const NOMBRE_GENERICO = 'Control de Desayunos';

    private const PRIMARIO = '#1D4ED8';

    private const SECUNDARIO = '#F59E0B';

    private const TEXTO_CLARO = '#FFFFFF';

    private const TEXTO_OSCURO = '#1C1917';

    private function __construct(
        public readonly ?Hotel $hotel,
        public readonly string $nombre,
        public readonly ?string $logo,
        public readonly string $iniciales,
        public readonly string $periodo,
        public readonly string $primario,
        public readonly string $primarioContraste,
        public readonly string $secundario,
        public readonly string $secundarioContraste,
    ) {}

    /** Marca de la petición actual; se calcula una sola vez por petición. */
    public static function actual(Request $request): self
    {
        if (! $request->attributes->has(self::class)) {
            $request->attributes->set(self::class, self::de(Hotel::actual()));
        }

        return $request->attributes->get(self::class);
    }

    public static function de(?Hotel $hotel): self
    {
        $nombre = $hotel?->nombre ?: self::NOMBRE_GENERICO;

        return new self(
            hotel: $hotel,
            nombre: $nombre,
            logo: self::urlLogo($hotel?->logo),
            iniciales: self::iniciales($nombre),
            // Solo para mostrar: no crea el periodo.
            periodo: 'Semana '.Periodo::codigoDe(now()->timezone(config('app.timezone'))),
            primario: self::PRIMARIO,
            primarioContraste: self::contraste(self::PRIMARIO),
            secundario: self::SECUNDARIO,
            secundarioContraste: self::contraste(self::SECUNDARIO),
        );
    }

    /** `logo` admite una URL completa o una ruta del disco público (logos/archivo.png). */
    private static function urlLogo(?string $ruta): ?string
    {
        if (blank($ruta)) {
            return null;
        }

        return Str::startsWith($ruta, ['http://', 'https://', '/']) ? $ruta : asset('storage/'.$ruta);
    }

    private static function iniciales(string $nombre): string
    {
        return Str::of($nombre)
            ->explode(' ')
            ->reject(fn (string $palabra) => $palabra === '' || in_array(Str::lower($palabra), ['de', 'del', 'el', 'la', 'las', 'los', 'y'], true))
            ->take(2)
            ->map(fn (string $palabra) => Str::upper(Str::substr($palabra, 0, 1)))
            ->implode('');
    }

    /** Texto claro u oscuro, según cuál contraste más con el fondo (fórmula WCAG). */
    private static function contraste(string $fondo): string
    {
        $base = self::luminancia($fondo) + 0.05;
        $conClaro = (self::luminancia(self::TEXTO_CLARO) + 0.05) / $base;
        $conOscuro = $base / (self::luminancia(self::TEXTO_OSCURO) + 0.05);

        return $conClaro >= $conOscuro ? self::TEXTO_CLARO : self::TEXTO_OSCURO;
    }

    private static function luminancia(string $hex): float
    {
        [$r, $g, $b] = array_map(function (string $canal): float {
            $c = hexdec($canal) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
