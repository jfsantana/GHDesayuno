<?php

namespace App\Support;

use App\Models\Empresa;
use App\Models\Evento;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Identidad visual (nombre, logo, colores y evento activo) que usan los layouts.
 */
final class Marca
{
    private const NOMBRE_GENERICO = 'Eventos Parroquiales';

    private const PRIMARIO = '#1D4ED8';

    private const SECUNDARIO = '#F59E0B';

    private const TEXTO_CLARO = '#FFFFFF';

    private const TEXTO_OSCURO = '#1C1917';

    private function __construct(
        public readonly ?Empresa $empresa,
        public readonly ?Evento $evento,
        public readonly string $nombre,
        public readonly ?string $logo,
        public readonly string $iniciales,
        public readonly string $primario,
        public readonly string $primarioContraste,
        public readonly string $secundario,
        public readonly string $secundarioContraste,
    ) {}

    /** Marca de la petición actual; se calcula una sola vez por petición. */
    public static function actual(Request $request): self
    {
        if (! $request->attributes->has(self::class)) {
            $request->attributes->set(self::class, self::de(self::resolverEmpresa($request)));
        }

        return $request->attributes->get(self::class);
    }

    public static function de(?Empresa $empresa): self
    {
        $nombre = $empresa?->nombre ?: self::NOMBRE_GENERICO;
        $primario = self::color($empresa?->color_primario, self::PRIMARIO);
        $secundario = self::color($empresa?->color_secundario, self::SECUNDARIO);

        return new self(
            empresa: $empresa,
            evento: $empresa?->eventoActivo,
            nombre: $nombre,
            logo: self::urlLogo($empresa?->logo_url),
            iniciales: self::iniciales($nombre),
            primario: $primario,
            primarioContraste: self::contraste($primario),
            secundario: $secundario,
            secundarioContraste: self::contraste($secundario),
        );
    }

    /**
     * Con sesión iniciada: la empresa de trabajo (la propia, o la elegida por el superadmin).
     * Sin sesión:
     * 1. La indicada con ?empresa=slug o con el subdominio (purisima.dominio.com).
     * 2. La única empresa activa. Si hay varias y no hay pista, marca genérica.
     */
    private static function resolverEmpresa(Request $request): ?Empresa
    {
        if ($request->user()) {
            return EmpresaDeTrabajo::para($request);
        }

        $activas = fn () => Empresa::query()->where('activo', true);

        foreach ([$request->query('empresa'), Str::before($request->getHost(), '.')] as $slug) {
            if (is_string($slug) && $slug !== '' && $empresa = $activas()->where('slug', $slug)->first()) {
                return $empresa;
            }
        }

        $candidatas = $activas()->limit(2)->get();

        return $candidatas->count() === 1 ? $candidatas->first() : null;
    }

    /** `logo_url` admite una URL completa o una ruta del disco público (logos/archivo.png). */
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

    /** Solo se aceptan colores #RRGGBB, porque se imprimen dentro de una hoja de estilos. */
    private static function color(?string $valor, string $porDefecto): string
    {
        return preg_match('/^#[0-9a-f]{6}\z/i', (string) $valor) ? $valor : $porDefecto;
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
