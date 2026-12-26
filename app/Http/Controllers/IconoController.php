<?php

namespace App\Http\Controllers;

use App\Support\Marca;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Icono de la pestaña del navegador: el logo del hotel o, si no tiene, sus iniciales sobre el color principal.
 * Sin sesión ni datos de la persona: lo pide el navegador solo, también en la pantalla de acceso.
 */
class IconoController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $marca = Marca::actual($request);

        if ($marca->logo) {
            return redirect()->away($marca->logo);
        }

        return response(self::svg($marca), 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /** Cuadrado redondeado del color principal con las iniciales del hotel. */
    public static function svg(Marca $marca): string
    {
        $iniciales = htmlspecialchars($marca->iniciales !== '' ? $marca->iniciales : 'GH', ENT_QUOTES | ENT_XML1, 'UTF-8');
        $tamano = mb_strlen($iniciales) > 1 ? 30 : 38;

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            ."<rect width=\"64\" height=\"64\" rx=\"14\" fill=\"{$marca->primario}\"/>"
            ."<text x=\"32\" y=\"33\" font-family=\"Arial, Helvetica, sans-serif\" font-weight=\"700\" font-size=\"{$tamano}\" fill=\"{$marca->primarioContraste}\" text-anchor=\"middle\" dominant-baseline=\"central\">{$iniciales}</text>"
            .'</svg>';
    }
}
