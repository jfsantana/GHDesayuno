<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SesionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->autenticar();

        $request->session()->regenerate();
        // Cada rol entra siempre a su pantalla principal, no a la última URL pedida.
        $request->session()->forget('url.intended');

        $usuario = $request->user();

        return redirect()->route($usuario->rutaInicio())
            ->with('exito', "¡Hola, {$usuario->name}! Ya puedes comenzar.");
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Conserva el branding de su iglesia en la pantalla de acceso.
        $slug = $request->user()->empresa?->slug;

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login', array_filter(['empresa' => $slug]))
            ->with('exito', 'Cerraste sesión correctamente.');
    }
}
